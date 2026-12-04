<?php

namespace App\Console\Commands;

use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Services\CompetencyGapAnalysisService;
use App\Support\FilipinoNameSex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Turns the named respondents of the RP evaluation dataset into trainee
 * records: someone who evaluated a training's Resource Person attended that
 * training. Only the name is known — sex is guessed from the first name
 * (FilipinoNameSex, else left blank), location is left "Not specified",
 * and no login account or email is created. Everything is tagged
 * source = rp_evaluation_dataset so it can be reviewed or removed as a set.
 *
 * Anonymous rows ("N/A"), one-word names and organisation names are
 * skipped; spelling variants of the same first + last name are merged;
 * a name that already exists in the system gets the attendance added to
 * that trainee instead of a duplicate. Safe to re-run.
 */
class ImportRpRespondents extends Command
{
    public const SOURCE = 'rp_evaluation_dataset';

    protected $signature = 'import:rp-respondents {--dry-run : Show what would be created without saving}';

    protected $description = 'Create trainees and their attendance from the named respondents of the RP evaluation dataset';

    private const TITLES = ['mr', 'mrs', 'ms', 'miss', 'engr', 'eng', 'dr', 'doc', 'hon', 'atty', 'prof', 'sir', 'maam', 'madam', 'brgy', 'kgd', 'kag'];

    private const ORG_WORDS = ['association', 'assoc', 'asso', 'coop', 'cooperative', 'farmers', 'group', 'office', 'lgu', 'municipal',
        'barangay', 'inc', 'corp', 'center', 'school', 'university', 'college', 'agency', 'n/a', 'none', 'unknown', 'anonymous', 'participant', 'trainee'];

    private const SURNAME_PARTICLES = ['de', 'del', 'dela', 'delos', 'de los', 'la', 'las', 'los', 'san', 'sta', 'santa', 'van', 'von', 'di', 'da'];

    private const SUFFIXES = ['jr', 'sr', 'ii', 'iii', 'iv'];

    public function handle(): int
    {
        $programs = TrainingProgram::withHistorical()->whereNotNull('description')->get()
            ->mapWithKeys(fn ($p) => preg_match('/Training code:\s*(\S+)/', $p->description, $m) ? [strtoupper($m[1]) => $p] : [])
            ->filter();
        $this->info("Training programs with a training code: {$programs->count()}");

        $rows = DB::table('historical_rp_evaluations')
            ->whereNotNull('respondent_name')
            ->select('respondent_name', 'training_code', 'delivery_date', 'respondent_num')
            ->orderBy('id')
            ->get();

        $people = [];
        $skipped = ['one word / initials only' => [], 'organisation or placeholder' => [], 'training not found' => []];

        foreach ($rows as $row) {
            $parsed = $this->parseName($row->respondent_name);
            if (is_string($parsed)) {
                $skipped[$parsed][strtolower(trim($row->respondent_name))] = $row->respondent_name;

                continue;
            }
            $program = $programs[strtoupper(trim((string) $row->training_code))] ?? null;
            if (! $program) {
                $skipped['training not found'][$row->training_code] = $row->training_code;

                continue;
            }

            $key = $parsed['key'];
            $person = &$people[$key];
            $person ??= ['variants' => [], 'trainings' => []];
            $person['variants'][] = $parsed;
            $date = $row->delivery_date ?: $program->start_date?->toDateString();
            $t = &$person['trainings'][$program->id];
            $t ??= ['program' => $program, 'date' => $date, 'respondent' => $row->respondent_num];
            if ($date && $date < $t['date']) {
                $t['date'] = $date;
            }
            unset($person, $t);
        }

        // Best display name per person: the most complete variant (with a middle initial / suffix).
        $existing = TraineeProfile::withHistorical()->get()->groupBy(fn ($t) => $this->key($t->first_name, $t->last_name));

        $toCreate = 0;
        $toAttach = 0;
        $attendances = 0;
        $sexCounts = ['Female' => 0, 'Male' => 0, 'Not specified' => 0];
        foreach ($people as $key => &$person) {
            usort($person['variants'], fn ($a, $b) => strlen($b['middle'].$b['suffix']) <=> strlen($a['middle'].$a['suffix']));
            $person['name'] = $person['variants'][0];
            $person['existing'] = $existing[$key][0] ?? null;
            $person['sex'] = $person['existing'] ? null : FilipinoNameSex::guess($person['name']['first']);
            $person['existing'] ? $toAttach++ : $toCreate++;
            if (! $person['existing']) {
                $sexCounts[$person['sex'] ?? 'Not specified']++;
            }
            $attendances += count($person['trainings']);
        }
        unset($person);

        $this->table(['', 'Count'], [
            ['Named evaluation rows read', $rows->count()],
            ['People (after merging spelling variants)', count($people)],
            ['  → new trainee records', $toCreate],
            ['  → already in the system (attendance added)', $toAttach],
            ['Attendance records (person × training)', $attendances],
            ['Sex guessed Female / Male / Not specified', implode(' / ', $sexCounts)],
            ['Skipped: one word / initials only', count($skipped['one word / initials only'])],
            ['Skipped: organisation or placeholder', count($skipped['organisation or placeholder'])],
            ['Skipped: training not found', count($skipped['training not found'])],
        ]);

        $sample = collect($people)->take(12)->map(fn ($p) => [
            trim($p['name']['first'].' '.$p['name']['middle'].' '.$p['name']['last'].' '.$p['name']['suffix']),
            $p['existing'] ? 'existing #'.$p['existing']->id : ($p['sex'] ?? 'Not specified'),
            count($p['trainings']),
        ])->values()->all();
        $this->table(['Sample name', 'Sex / match', 'Trainings'], $sample);
        $this->line('Skipped examples: '.collect($skipped['one word / initials only'])->take(8)->implode(', ').' | '.collect($skipped['organisation or placeholder'])->take(6)->implode(', '));

        if ($this->option('dry-run')) {
            $this->comment('Dry run — nothing saved.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($people) {
            foreach ($people as $person) {
                $trainee = $person['existing'] ?? TraineeProfile::create([
                    'first_name' => $person['name']['first'],
                    'middle_name' => $person['name']['middle'] ?: null,
                    'last_name' => $person['name']['last'],
                    'suffix' => $person['name']['suffix'] ?: null,
                    'sex' => $person['sex'],
                    'source' => self::SOURCE,
                ]);

                foreach ($person['trainings'] as $t) {
                    $already = TrainingHistory::withHistorical()
                        ->where('trainee_id', $trainee->id)
                        ->where('training_program_id', $t['program']->id)
                        ->exists();
                    if ($already) {
                        continue;
                    }
                    TrainingHistory::create([
                        'trainee_id' => $trainee->id,
                        'training_program_id' => $t['program']->id,
                        'chain_levels' => $t['program']->chain_levels,
                        'date_attended' => $t['date'] ?? $t['program']->start_date,
                        'remarks' => 'Imported from the RP evaluation dataset'.($t['respondent'] ? " (respondent #{$t['respondent']})" : '').'.',
                        'source' => self::SOURCE,
                    ]);
                }
            }
        });

        CompetencyGapAnalysisService::forgetStandards();
        $this->info('Saved.');

        return self::SUCCESS;
    }

    /** @return array{first: string, middle: string, last: string, suffix: string, key: string}|string  parsed name, or the skip reason */
    private function parseName(string $raw): array|string
    {
        $name = trim(preg_replace('/\s+/', ' ', str_replace(['’', '`'], "'", $raw)));
        $lower = mb_strtolower($name);

        foreach (self::ORG_WORDS as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/u', $lower)) {
                return 'organisation or placeholder';
            }
        }
        if (preg_match('/\d|@|\//', $name)) {
            return 'organisation or placeholder';
        }

        $tokens = preg_split('/[\s,]+/', $name, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_values(array_filter($tokens, fn ($t) => ! in_array(rtrim(mb_strtolower($t), '.'), self::TITLES, true)));

        $suffix = '';
        if ($tokens && in_array(rtrim(mb_strtolower(end($tokens)), '.'), self::SUFFIXES, true)) {
            $suffix = $this->titleCase(rtrim(array_pop($tokens), '.')).(in_array(mb_strtolower(rtrim(end($tokens) ?: '', '.')), ['jr', 'sr'], true) ? '.' : '');
            $suffix = in_array(mb_strtolower($suffix), ['jr', 'sr'], true) ? $suffix.'.' : $suffix;
        }

        // Need at least a first and a last name made of real words (not just initials).
        $words = array_filter($tokens, fn ($t) => mb_strlen(rtrim($t, '.')) > 1);
        if (count($tokens) < 2 || count($words) < 2) {
            return 'one word / initials only';
        }

        // Last name, keeping particles: "Dela Cruz", "De Los Santos", "San Jose".
        $last = [array_pop($tokens)];
        while ($tokens && in_array(mb_strtolower(rtrim(end($tokens), '.')), self::SURNAME_PARTICLES, true)) {
            array_unshift($last, array_pop($tokens));
        }
        if (count($tokens) >= 2 && mb_strtolower(end($tokens)) === 'los' && mb_strtolower($tokens[count($tokens) - 2]) === 'de') {
            array_unshift($last, array_pop($tokens), array_pop($tokens));
        }

        // A trailing initial is the middle initial ("Juan B. Dela Cruz").
        $middle = '';
        if (count($tokens) >= 2 && mb_strlen(rtrim(end($tokens), '.')) <= 2) {
            $middle = mb_strtoupper(rtrim(array_pop($tokens), '.')).'.';
        }
        if (! $tokens) {
            return 'one word / initials only';
        }

        $first = $this->titleCase(implode(' ', $tokens));
        $lastName = $this->titleCase(implode(' ', $last));
        if (mb_strlen(rtrim($first, '.')) < 2 || mb_strlen($lastName) < 2) {
            return 'one word / initials only';
        }

        return ['first' => $first, 'middle' => $middle, 'last' => $lastName, 'suffix' => $suffix, 'key' => $this->key($first, $lastName)];
    }

    private function key(?string $first, ?string $last): string
    {
        $norm = fn ($s) => preg_replace('/[^a-zñ]/u', '', mb_strtolower((string) $s));

        return $norm($first).'|'.$norm($last);
    }

    /** "JUAN DELA CRUZ" / "juan dela cruz" → "Juan Dela Cruz"; leaves mixed case ("McDonald") alone. */
    private function titleCase(string $s): string
    {
        if ($s === mb_strtoupper($s) || $s === mb_strtolower($s)) {
            return mb_convert_case(mb_strtolower($s), MB_CASE_TITLE, 'UTF-8');
        }

        return $s;
    }
}
