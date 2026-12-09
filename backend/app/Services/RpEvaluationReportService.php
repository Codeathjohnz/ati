<?php

namespace App\Services;

use App\Models\HistoricalRpEvaluation;
use App\Models\HistoricalRpTopicEvaluation;
use App\Models\RpEvaluation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Resource Person evaluation reports in the same layout as ATI's own
 * exports (RP_Full_Evaluation_Report / RP_Topic_Evaluation_Report): the
 * imported dataset rows plus the evaluations trainees submitted in the
 * portal (demonstration accounts left out).
 *
 * Portal topic answers are words; the exports use numbers. The dataset's
 * most common answer is (3, 2, 2) = "Very relevant, Just right, Effective",
 * so: relevance 3/2/1, time allocation 2 = Just right / 1 = Need
 * improvement, methodology 2 = Effective / 1 = Not effective.
 */
class RpEvaluationReportService
{
    public const FULL_HEADERS = [
        'Respondent Num', 'Respondent Name', 'Rp Code', 'Training Code', 'Resource Person Name', 'Training Title', 'Delivery Date',
        'Clarity Objectives', 'Topic Organization', 'Clarity Presentation', 'Instructional Aids Quality', 'Teaching Ability',
        'Question Answering Ability', 'Participant Interest', 'Time Management', 'Topic Ending', 'Overall Satisfaction',
        'Liked About Rp', 'Disliked About Rp', 'Other Remarks',
    ];

    public const TOPIC_HEADERS = [
        'Respondent Num', 'Respondent Name', 'Rp Code', 'Training Code', 'Resource Person Name', 'Training Title', 'Delivery Date',
        'Topics Discussed', 'Relevance', 'Time Allocation', 'Suggested Time Allocation', 'Methodology Used', 'Suggested Methodology',
    ];

    private const RATINGS = [
        'clarity_objectives', 'topic_organization', 'clarity_presentation', 'instructional_aids_quality', 'teaching_ability',
        'question_answering_ability', 'participant_interest', 'time_management', 'topic_ending', 'overall_satisfaction',
    ];

    private const RELEVANCE = ['very relevant' => 3, 'somewhat relevant' => 2, 'not at all relevant' => 1];

    private const TIME = ['just right' => 2, 'need improvement' => 1];

    private const METHOD = ['effective' => 2, 'not effective' => 1];

    /**
     * Yields the report's rows (without the header), newest delivery first;
     * within one training the respondents stay in order (1, 2, 3…).
     */
    public function rows(string $type, Request $request): \Generator
    {
        // Portal evaluations are few: build them up front, then merge them in by date.
        $portal = $this->portalRows($type, $request);
        $p = 0;

        $historical = ($type === 'topic' ? HistoricalRpTopicEvaluation::query() : HistoricalRpEvaluation::query())
            ->orderByDesc('delivery_date')->orderBy('training_code')->orderBy('resource_person_name')->orderBy('respondent_num')->orderBy('id');
        $this->filter($historical, $request, 'delivery_date', 'training_title', 'training_code', 'resource_person_name');
        foreach ($historical->lazy(1000) as $h) {
            $date = $h->delivery_date?->toDateString();
            while ($p < count($portal) && $portal[$p][6] > (string) $date) {
                yield $portal[$p++];
            }
            yield $type === 'topic'
                ? [$h->respondent_num, $h->respondent_name, $h->rp_code, $h->training_code, $h->resource_person_name, $h->training_title,
                    $date, $h->topic, $h->relevance, $h->time_allocation, $h->suggested_time_allocation,
                    $h->methodology, $h->suggested_methodology]
                : [$h->respondent_num, $h->respondent_name, $h->rp_code, $h->training_code, $h->resource_person_name, $h->training_title,
                    $date, ...array_map(fn ($k) => $h->{$k}, self::RATINGS),
                    $h->liked_about_rp, $h->disliked_about_rp, $h->other_remarks];
        }
        while ($p < count($portal)) {
            yield $portal[$p++];
        }
    }

    /** Evaluations submitted in the portal, newest training first, numbered per training + Resource Person like the exports. */
    private function portalRows(string $type, Request $request): array
    {
        $rpCodes = $this->rpCodes();
        $evaluations = RpEvaluation::query()
            ->with(['trainee', 'trainingHistory.trainingProgram'])
            ->whereHas('trainee', fn ($q) => $q->where(fn ($q) => $q->whereNull('source')->orWhere('source', '<>', 'demo')))
            ->whereHas('trainingHistory.trainingProgram', function ($q) use ($request) {
                $this->filter($q, $request, 'start_date', 'name', 'tmis_code', null);
            })
            ->when($request->filled('resource_person'), fn ($q) => $q->where('resource_person', 'like', '%'.$request->string('resource_person').'%'))
            ->orderBy('id')
            ->get()
            ->sortBy(fn ($e) => [$e->trainingHistory?->trainingProgram?->start_date?->toDateString(), $e->training_history_id]);

        $counters = [];
        $groups = [];
        foreach ($evaluations as $e) {
            $program = $e->trainingHistory?->trainingProgram;
            $rp = $e->resource_person ?: ($program?->resource_person_name ?? '');
            $key = $program?->id.'|'.mb_strtolower($rp);
            $num = $counters[$key] = ($counters[$key] ?? 0) + 1;
            $base = [$num, $e->trainee?->full_name ?: 'N/A', $rpCodes[mb_strtolower(trim($rp))] ?? null, $program?->tmis_code, $rp,
                $program?->name, $program?->start_date?->toDateString()];

            if ($type === 'topic') {
                foreach ($e->topic_ratings ?? [] as $t) {
                    $groups[$key][] = [...$base, $t['topic'] ?? null,
                        self::RELEVANCE[mb_strtolower($t['relevance'] ?? '')] ?? null,
                        self::TIME[mb_strtolower($t['time_allocation'] ?? '')] ?? null,
                        $t['suggested_time'] ?? null,
                        self::METHOD[mb_strtolower($t['methodology'] ?? '')] ?? null,
                        $t['suggested_methodology'] ?? null];
                }
            } else {
                $groups[$key][] = [...$base, ...array_map(fn ($k) => $e->{$k}, self::RATINGS), $e->liked_about_rp, $e->disliked_about_rp, $e->other_remarks];
            }
        }

        // Newest training first; each training's respondents keep their order.
        $groups = array_values($groups);
        usort($groups, fn ($a, $b) => strcmp((string) $b[0][6], (string) $a[0][6]));

        return array_merge([], ...$groups);
    }

    /** "Mary Grace B. Salve" => "#RP-S4YZD", from the dataset, so the same RP keeps their code. */
    private function rpCodes(): array
    {
        return HistoricalRpEvaluation::query()
            ->select('resource_person_name', DB::raw('MAX(rp_code) as rp_code'))
            ->whereNotNull('rp_code')
            ->groupBy('resource_person_name')
            ->pluck('rp_code', 'resource_person_name')
            ->mapWithKeys(fn ($code, $name) => [mb_strtolower(trim($name)) => $code])
            ->all();
    }

    private function filter($query, Request $request, string $dateColumn, string $titleColumn, string $codeColumn, ?string $rpColumn): void
    {
        if ($request->filled('date_from')) {
            $query->whereDate($dateColumn, '>=', $request->date('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate($dateColumn, '<=', $request->date('date_to'));
        }
        if ($request->filled('training')) {
            $term = '%'.$request->string('training').'%';
            $query->where(fn ($q) => $q->where($titleColumn, 'like', $term)->orWhere($codeColumn, 'like', $term));
        }
        if ($rpColumn && $request->filled('resource_person')) {
            $query->where($rpColumn, 'like', '%'.$request->string('resource_person').'%');
        }
    }
}
