<?php

namespace App\Services;

use App\Models\RpEvaluation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ranks Resource Persons from trainee evaluations — the imported historical
 * RP evaluation reports plus evaluations submitted through the portal.
 *
 *  Rating score (70%)  — each response's mean of the 10 criteria (1–5),
 *                        averaged per RP, then Bayesian-adjusted toward the
 *                        overall mean so a handful of perfect scores can't
 *                        outrank hundreds of near-perfect ones.
 *  Comment score (30%) — every Liked / Disliked / Other Remarks comment run
 *                        through CommentSentiment; net sentiment
 *                        (positive − negative) / commented, likewise
 *                        Bayesian-adjusted.
 *
 * RPs are identified by their RP code (names are typed many ways); codes
 * whose normalized names match are merged as the same person.
 */
class RpRankingService
{
    public const CACHE_KEY = 'rp-rankings:v1';

    public const RATING_WEIGHT = 0.7;

    public const COMMENT_WEIGHT = 0.3;

    /** Prior strength: "pretend every RP starts with this many average responses / comments". */
    private const RATING_PRIOR = 20;

    private const COMMENT_PRIOR = 10;

    public const CRITERIA = [
        'clarity_objectives' => 'Clarity of objectives',
        'topic_organization' => 'Organization of topic',
        'clarity_presentation' => 'Clarity of presentation',
        'instructional_aids_quality' => 'Instructional aids',
        'teaching_ability' => 'Teaching ability',
        'question_answering_ability' => 'Answering questions',
        'participant_interest' => 'Sustaining interest',
        'time_management' => 'Time management',
        'topic_ending' => 'Ending the topic',
        'overall_satisfaction' => 'Overall satisfaction',
    ];

    private const COMMENT_FIELDS = ['liked_about_rp' => false, 'disliked_about_rp' => true, 'other_remarks' => false];

    private const TITLES = ['mr', 'mrs', 'ms', 'miss', 'dr', 'doc', 'engr', 'eng', 'prof', 'sir', 'maam', 'ma', 'am', 'dvm', 'phd', 'msc', 'rn'];

    public function __construct(private CommentSentiment $sentiment)
    {
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Every RP with its summary scores (ranked ones first). Cached for 30 minutes. */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(30), fn () => $this->compute());
    }

    private function compute(): array
    {
        $groups = [];        // key => accumulated data
        $codeToKey = [];     // rp code => group key
        $nameToKey = [];     // normalized name => group key

        $keyFor = function (?string $code, ?string $name) use (&$codeToKey, &$nameToKey): string {
            $norm = $this->normalizeName($name);
            if ($code && isset($codeToKey[$code])) {
                $key = $codeToKey[$code];
            } elseif ($norm !== '' && isset($nameToKey[$norm])) {
                $key = $nameToKey[$norm];
            } else {
                $key = $code ? ltrim($code, '#') : 'name-'.substr(md5($norm), 0, 10);
            }
            if ($code) {
                $codeToKey[$code] ??= $key;
            }
            if ($norm !== '') {
                $nameToKey[$norm] ??= $key;
            }

            return $key;
        };

        $rows = DB::table('historical_rp_evaluations')
            ->select(['rp_code', 'resource_person_name', 'training_code', 'training_title', 'delivery_date',
                ...array_keys(self::CRITERIA), ...array_keys(self::COMMENT_FIELDS)])
            ->orderBy('id')
            ->cursor();

        $autofill = $this->autofillAliases();

        foreach ($rows as $row) {
            [$code, $name] = $this->identify($row->rp_code, $row->resource_person_name);
            if ($code) {
                $code = $autofill[($row->training_code ?? '').'|'.$code] ?? $code;
            }
            $this->accumulate($groups, $keyFor($code, $name), $code, $name, (array) $row, 'historical',
                $row->training_code ?: $row->training_title, $row->training_title, $row->delivery_date);
        }

        // Portal evaluations: each one names the RP it rates. An older whole-training
        // evaluation (no RP named) is attributed only when its program has exactly one RP.
        RpEvaluation::with('trainingHistory.trainingProgram', 'trainee')->orderBy('id')->each(function (RpEvaluation $e) use (&$groups, $keyFor) {
            $program = $e->trainingHistory?->trainingProgram;
            // Demonstration accounts' ratings never count toward a real RP's ranking.
            if (! $program || $e->trainee?->source === 'demo') {
                return;
            }
            $rpNames = $program->resourcePersons();
            $name = $e->resource_person ?? (count($rpNames) === 1 ? $rpNames[0] : null);
            if ($name === null) {
                return;
            }
            $this->accumulate($groups, $keyFor(null, $name), null, $name, $e->getAttributes(), 'portal',
                'program-'.$program->id, $program->name, $program->start_date?->toDateString());
        }, 200);

        return $this->score($groups);
    }

    private function accumulate(array &$groups, string $key, ?string $code, ?string $name, array $row, string $source, ?string $trainingKey, ?string $trainingTitle, ?string $date): void
    {
        $g = &$groups[$key];
        $g ??= [
            'key' => $key, 'codes' => [], 'names' => [], 'responses' => 0, 'response_mean_sum' => 0.0,
            'criteria_sum' => array_fill_keys(array_keys(self::CRITERIA), 0), 'criteria_n' => array_fill_keys(array_keys(self::CRITERIA), 0),
            'overall_dist' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
            'comments' => ['positive' => 0, 'negative' => 0, 'neutral' => 0, 'no_complaint' => 0], 'sentiment_sum' => 0.0,
            'trainings' => [], 'sources' => [],
        ];

        if ($code) {
            $g['codes'][$code] = true;
        }
        if ($name && ! str_starts_with($name, '#')) {
            $clean = preg_replace('/\s+/', ' ', trim($name));
            $g['names'][$clean] = ($g['names'][$clean] ?? 0) + 1;
        }
        $g['sources'][$source] = true;

        $values = [];
        foreach (self::CRITERIA as $field => $_) {
            $v = isset($row[$field]) && is_numeric($row[$field]) ? (int) $row[$field] : null;
            if ($v !== null && $v >= 1 && $v <= 5) {
                $values[] = $v;
                $g['criteria_sum'][$field] += $v;
                $g['criteria_n'][$field]++;
            }
        }
        if ($values !== []) {
            $g['responses']++;
            $g['response_mean_sum'] += array_sum($values) / count($values);
        }
        $overall = (int) ($row['overall_satisfaction'] ?? 0);
        if ($overall >= 1 && $overall <= 5) {
            $g['overall_dist'][$overall]++;
        }

        foreach (self::COMMENT_FIELDS as $field => $isDislike) {
            $text = trim((string) ($row[$field] ?? ''));
            if ($text === '') {
                continue;
            }
            $r = $this->sentiment->analyze($text, $isDislike);
            $g['comments'][$r['label']]++;
        }

        if ($trainingKey) {
            $t = &$g['trainings'][$trainingKey];
            $t ??= ['title' => $trainingTitle, 'date' => $date, 'responses' => 0];
            $t['responses']++;
            if ($date && (! $t['date'] || $date < $t['date'])) {
                $t['date'] = $date;
            }
        }
    }

    private function score(array $groups): array
    {
        $totalResponses = array_sum(array_column($groups, 'responses'));
        $globalRating = $totalResponses > 0 ? array_sum(array_column($groups, 'response_mean_sum')) / $totalResponses : 4.5;

        $globalPos = $globalNeg = $globalCommented = 0;
        foreach ($groups as $g) {
            $globalPos += $g['comments']['positive'];
            $globalNeg += $g['comments']['negative'];
            $globalCommented += $g['comments']['positive'] + $g['comments']['negative'] + $g['comments']['neutral'];
        }
        $globalNet = $globalCommented > 0 ? ($globalPos - $globalNeg) / $globalCommented : 0;

        // All-RP average per criterion — the yardstick each RP is compared against.
        $criteriaAverage = [];
        foreach (self::CRITERIA as $field => $_) {
            $sum = array_sum(array_map(fn ($g) => $g['criteria_sum'][$field], $groups));
            $n = array_sum(array_map(fn ($g) => $g['criteria_n'][$field], $groups));
            $criteriaAverage[$field] = $n > 0 ? round($sum / $n, 2) : null;
        }

        $out = [];
        foreach ($groups as $g) {
            if ($g['responses'] === 0) {
                continue;
            }
            $avg = $g['response_mean_sum'] / $g['responses'];
            $adjRating = ($g['response_mean_sum'] + self::RATING_PRIOR * $globalRating) / ($g['responses'] + self::RATING_PRIOR);

            $c = $g['comments'];
            $commented = $c['positive'] + $c['negative'] + $c['neutral'];
            $net = $commented > 0 ? ($c['positive'] - $c['negative']) / $commented : null;
            $adjNet = (($c['positive'] - $c['negative']) + self::COMMENT_PRIOR * $globalNet) / ($commented + self::COMMENT_PRIOR);

            $ratingScore = ($adjRating - 1) / 4 * 100;
            $commentScore = ($adjNet + 1) / 2 * 100;

            arsort($g['names']);
            $criteria = [];
            foreach (self::CRITERIA as $field => $label) {
                $criteria[$field] = $g['criteria_n'][$field] > 0 ? round($g['criteria_sum'][$field] / $g['criteria_n'][$field], 2) : null;
            }
            $trainings = array_values($g['trainings']);
            usort($trainings, fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']));

            $out[] = [
                'key' => $g['key'],
                'name' => array_key_first($g['names']) ?? (array_key_first($g['codes']) ?? 'Unknown'),
                'name_variants' => array_keys($g['names']),
                'codes' => array_keys($g['codes']),
                'responses' => $g['responses'],
                'trainings_count' => count($trainings),
                'latest_training' => $trainings[0]['date'] ?? null,
                'average_rating' => round($avg, 2),
                'rating_score' => round($ratingScore, 1),
                'comment_score' => round($commentScore, 1),
                'overall_score' => round(self::RATING_WEIGHT * $ratingScore + self::COMMENT_WEIGHT * $commentScore, 1),
                'net_sentiment' => $net === null ? null : round($net, 3),
                'comments' => $c,
                'criteria' => $criteria,
                'overall_distribution' => $g['overall_dist'],
                'trainings' => $trainings,
                'sources' => array_keys($g['sources']),
            ];
        }

        usort($out, fn ($a, $b) => [$b['overall_score'], $b['responses']] <=> [$a['overall_score'], $a['responses']]);

        return [
            'generated_at' => now()->toIso8601String(),
            'global_average_rating' => round($globalRating, 2),
            'criteria_average' => $criteriaAverage,
            'weights' => ['rating' => self::RATING_WEIGHT, 'comments' => self::COMMENT_WEIGHT],
            'rps' => $out,
        ];
    }

    /** The individual comments for one RP, labelled, for the detail view. */
    public function comments(array $rp): array
    {
        $codes = $rp['codes'];
        $names = $rp['name_variants'];

        $query = DB::table('historical_rp_evaluations')
            ->select(['rp_code', 'resource_person_name', 'training_title', 'delivery_date', ...array_keys(self::COMMENT_FIELDS)])
            ->where(function ($q) use ($codes, $names) {
                $q->whereIn('rp_code', $codes ?: ['__none__'])
                    ->orWhere(fn ($q) => $q->whereNull('rp_code')->whereIn('resource_person_name', [...$codes, ...$names] ?: ['__none__']));
            });

        $out = ['positive' => [], 'negative' => []];
        foreach ($query->cursor() as $row) {
            foreach (self::COMMENT_FIELDS as $field => $isDislike) {
                $text = trim((string) ($row->{$field} ?? ''));
                if ($text === '') {
                    continue;
                }
                $r = $this->sentiment->analyze($text, $isDislike);
                if (in_array($r['label'], ['positive', 'negative'], true)) {
                    $out[$r['label']][] = [
                        'text' => $text,
                        'score' => $r['score'],
                        'field' => $field,
                        'training' => $row->training_title,
                        'date' => $row->delivery_date,
                    ];
                }
            }
        }

        // Most telling first: strongest score, then longer (more specific) comments; drop exact repeats.
        $rank = fn (array $list, int $dir) => array_slice(array_values(array_reduce(
            collect($list)->sortBy([fn ($a, $b) => $dir * ($b['score'] <=> $a['score']), fn ($a, $b) => mb_strlen($b['text']) <=> mb_strlen($a['text'])])->all(),
            function ($carry, $c) { $k = mb_strtolower($c['text']); $carry[$k] ??= $c; return $carry; },
            []
        )), 0, 12);

        return ['positive' => $rank($out['positive'], 1), 'negative' => $rank($out['negative'], -1)];
    }

    /**
     * The exports contain Excel auto-fill runs: one RP's code dragged down a
     * column becomes #RP-3A6PG, #RP-3A7PG … #RP-3A35PG. Within one training,
     * three or more codes that differ only by a running number are the same
     * RP — map each to the first (lowest-numbered) code.
     *
     * @return array<string, string> "trainingCode|code" => canonical code
     */
    private function autofillAliases(): array
    {
        $pairs = DB::table('historical_rp_evaluations')
            ->selectRaw('training_code, COALESCE(rp_code, resource_person_name) AS code')
            ->distinct()
            ->get();

        $byPattern = [];
        foreach ($pairs as $p) {
            [$code] = $this->identify($p->code, $p->code);
            if (! $code || ! preg_match('/\d+/', $code)) {
                continue;
            }
            $byPattern[($p->training_code ?? '').'|'.preg_replace('/\d+/', '#', $code)][] = $code;
        }

        $aliases = [];
        foreach ($byPattern as $patternKey => $codes) {
            $codes = array_values(array_unique($codes));
            if (count($codes) < 3) {
                continue;
            }
            usort($codes, fn ($a, $b) => strnatcmp($a, $b));
            $training = strstr($patternKey, '|', true);
            foreach ($codes as $code) {
                $aliases[$training.'|'.$code] = $codes[0];
            }
        }

        return $aliases;
    }

    /** Some export rows carry the RP code in the name column and leave the code blank. */
    private function identify(?string $code, ?string $name): array
    {
        $code = $code ? strtoupper(trim($code)) : null;
        $name = $name ? trim($name) : null;
        if (! $code && $name && preg_match('/^#?RP-[A-Z0-9]+$/i', $name)) {
            $code = '#'.ltrim(strtoupper($name), '#');
            $name = null;
        }

        return [$code, $name];
    }

    /** "Mr. Melanio M. Catayas, Jr." → "melanio catayas jr" (titles and middle initials dropped). */
    private function normalizeName(?string $name): string
    {
        if (! $name || str_starts_with(trim($name), '#')) {
            return '';
        }
        $tokens = preg_split('/\s+/', trim(preg_replace('/[^a-zñ\s]/u', ' ', mb_strtolower($name))), -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_filter($tokens, fn ($t) => mb_strlen($t) > 1 && ! in_array($t, self::TITLES, true));

        return implode(' ', $tokens);
    }
}
