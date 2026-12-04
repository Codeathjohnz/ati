<?php

namespace App\Services;

use App\Models\Commodity;
use App\Models\TraineeProfile;
use App\Models\TrainingCourse;
use App\Models\TrainingProgram;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Competency Gap Analysis Algorithm (Chapter 3, Algorithm Design), driven by
 * the competency standards stored in the system.
 *
 * Deterministic and attendance-based only (per the study's delimitation —
 * no skills testing): for each commodity a trainee has trained in, the
 * training courses its standard marks as required are compared with the
 * courses the trainee has attended (Training History Records).
 *
 *  - A chain level is "required" for a commodity only when the standard has
 *    at least one required course at that level — Table 5's "Required
 *    Training" column — so a commodity ATI trains only at Production (e.g.
 *    Chicken & Eggs) never shows Post-Harvest…Consumption as gaps.
 *  - A gap is a required course (and its chain level) not yet attended.
 *  - Competency level per commodity = share of required courses completed:
 *    Foundational (< 50%), Developmental (50–99%), Advanced (100%) —
 *    the three-category progression of Martinez & Lopez (2023).
 *
 * When a trainee has no attendance linked to a standard yet, it falls back
 * to the default comparison against all five chain levels (Table 5).
 */
class CompetencyGapAnalysisService
{
    public const LEVEL_FOUNDATIONAL = 'Foundational';

    public const LEVEL_DEVELOPMENTAL = 'Developmental';

    public const LEVEL_ADVANCED = 'Advanced';

    public const STATUS_COMPLETE = 'Complete';

    public const STATUS_GAP = 'Incomplete (Gap)';

    public const STATUS_PARTIAL = 'Partially Complete (Gap)';

    public const STATUS_NOT_REQUIRED = 'Not Required';

    private const STANDARDS_CACHE = 'competency-standards:v1';

    public static function forgetStandards(): void
    {
        Cache::forget(self::STANDARDS_CACHE);
    }

    public static function levelFor(?float $percent): ?string
    {
        if ($percent === null) {
            return null;
        }

        return $percent >= 100 ? self::LEVEL_ADVANCED : ($percent >= 50 ? self::LEVEL_DEVELOPMENTAL : self::LEVEL_FOUNDATIONAL);
    }

    /**
     * Overall chain-level view (Table 5 shape).
     *
     * @return array<int, array{chain_level: string, required: bool, completed: bool, status: string}>
     */
    public function analyze(TraineeProfile $trainee): array
    {
        return $this->summarize($trainee)['chain_levels'];
    }

    public function summarize(TraineeProfile $trainee): array
    {
        $history = $trainee->relationLoaded('trainingHistory')
            ? $trainee->trainingHistory
            : $trainee->trainingHistory()->get();
        $history->loadMissing('trainingProgram');

        $attendedLevels = $history->pluck('chain_levels')->flatten()->filter()->unique()->values()->all();
        $attendedCourseIds = $history->map(fn ($h) => $h->trainingProgram?->training_course_id)->filter()->unique()->values()->all();

        $standards = $this->standards();
        $commodities = collect($attendedCourseIds)
            ->map(fn ($id) => $standards['course_commodity'][$id] ?? null)
            ->filter()->unique()->values();

        // No attendance tied to a standard yet → default: all five levels required (Table 5).
        if ($commodities->isEmpty()) {
            $rows = collect(TrainingProgram::CHAIN_LEVELS)->map(fn ($level) => [
                'chain_level' => $level,
                'required' => true,
                'completed' => in_array($level, $attendedLevels, true),
                'status' => in_array($level, $attendedLevels, true) ? self::STATUS_COMPLETE : self::STATUS_GAP,
            ])->all();

            return $this->package($rows, [], 'default');
        }

        $byCommodity = $commodities
            ->map(fn ($commodityId) => $this->analyzeCommodity($standards['commodities'][$commodityId], $attendedCourseIds))
            ->sortBy('name')->values()->all();

        // Overall: a level is required if any of the trainee's commodities requires it, and a gap if any of them has a gap there.
        $rows = collect(TrainingProgram::CHAIN_LEVELS)->map(function ($level) use ($byCommodity, $attendedLevels) {
            $perCommodity = collect($byCommodity)->map(fn ($c) => collect($c['chain_levels'])->firstWhere('chain_level', $level));
            $required = $perCommodity->contains(fn ($r) => $r['required']);
            $hasGap = $perCommodity->contains(fn ($r) => $r['required'] && ! $r['completed']);

            return [
                'chain_level' => $level,
                'required' => $required,
                'completed' => $required ? ! $hasGap : in_array($level, $attendedLevels, true),
                'status' => ! $required ? self::STATUS_NOT_REQUIRED : ($hasGap ? self::STATUS_GAP : self::STATUS_COMPLETE),
            ];
        })->all();

        return $this->package($rows, $byCommodity, 'standard');
    }

    private function package(array $rows, array $byCommodity, string $basis): array
    {
        $gaps = collect($rows)->filter(fn ($r) => $r['required'] && ! $r['completed'])->pluck('chain_level')->values()->all();
        $requiredCourses = collect($byCommodity)->sum('required_count');
        $completedCourses = collect($byCommodity)->sum('completed_count');

        return [
            'basis' => $basis, // 'standard' = commodity competency standards; 'default' = all five chain levels
            'chain_levels' => array_values($rows),
            'gap_count' => count($gaps),
            'gaps' => $gaps,
            'has_gaps' => count($gaps) > 0,
            'commodities' => $byCommodity,
            'missing_course_count' => collect($byCommodity)->sum(fn ($c) => count($c['missing_courses'])),
            'overall_percent' => $requiredCourses > 0 ? round($completedCourses / $requiredCourses * 100) : null,
        ];
    }

    private function analyzeCommodity(array $commodity, array $attendedCourseIds): array
    {
        $courses = collect($commodity['courses']);
        $required = $courses->where('is_required', true);
        $attended = fn ($course) => in_array($course['id'], $attendedCourseIds, true);

        $levels = collect(TrainingProgram::CHAIN_LEVELS)->map(function ($level) use ($courses, $attended) {
            $requiredHere = $courses->where('chain_level', $level)->where('is_required', true);
            $done = $requiredHere->filter($attended)->count();
            $isRequired = $requiredHere->isNotEmpty();

            return [
                'chain_level' => $level,
                'required' => $isRequired,
                'completed' => $isRequired ? $done === $requiredHere->count() : $courses->where('chain_level', $level)->contains($attended),
                'required_courses' => $requiredHere->count(),
                'completed_courses' => $done,
                'status' => ! $isRequired ? self::STATUS_NOT_REQUIRED
                    : ($done === $requiredHere->count() ? self::STATUS_COMPLETE : ($done > 0 ? self::STATUS_PARTIAL : self::STATUS_GAP)),
            ];
        })->values()->all();

        $percent = $required->isNotEmpty() ? round($required->filter($attended)->count() / $required->count() * 100) : null;
        $mark = fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'chain_level' => $c['chain_level'], 'is_required' => $c['is_required'],
            'attended' => $attended($c), 'next_program' => $c['next_program']];

        return [
            'id' => $commodity['id'],
            'name' => $commodity['name'],
            'chain_levels' => $levels,
            'required_count' => $required->count(),
            'completed_count' => $required->filter($attended)->count(),
            'percent' => $percent,
            'competency_level' => self::levelFor($percent),
            'courses' => $courses->map($mark)->values()->all(),
            'missing_courses' => $required->reject($attended)->map($mark)->values()->all(),
            'gaps' => collect($levels)->filter(fn ($l) => $l['required'] && ! $l['completed'])->pluck('chain_level')->values()->all(),
        ];
    }

    /**
     * All commodities with their courses, cached briefly (the bulk gap list
     * analyses a page of trainees per request). Includes each course's next
     * upcoming/ongoing batch so a gap can link straight to a way to close it.
     */
    public function standards(): array
    {
        return Cache::remember(self::STANDARDS_CACHE, now()->addMinutes(10), function () {
            $next = TrainingProgram::query()
                ->whereNotNull('training_course_id')
                ->whereIn('status', TrainingProgram::JOINABLE_STATUSES)
                ->orderBy('start_date')
                ->get(['id', 'name', 'start_date', 'training_course_id'])
                ->groupBy('training_course_id')
                ->map(fn (Collection $batches) => [
                    'id' => $batches->first()->id,
                    'name' => $batches->first()->name,
                    'start_date' => $batches->first()->start_date?->toDateString(),
                ]);

            $commodities = Commodity::with(['courses' => fn ($q) => $q->orderBy('sort_order')->orderBy('name')])
                ->orderBy('sort_order')->orderBy('name')->get();

            $out = ['commodities' => [], 'course_commodity' => []];
            foreach ($commodities as $commodity) {
                $out['commodities'][$commodity->id] = [
                    'id' => $commodity->id,
                    'name' => $commodity->name,
                    'courses' => $commodity->courses->map(fn (TrainingCourse $c) => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'chain_level' => $c->chain_level,
                        'is_required' => $c->is_required,
                        'next_program' => $next[$c->id] ?? null,
                    ])->all(),
                ];
                foreach ($commodity->courses as $course) {
                    $out['course_commodity'][$course->id] = $commodity->id;
                }
            }

            return $out;
        });
    }
}
