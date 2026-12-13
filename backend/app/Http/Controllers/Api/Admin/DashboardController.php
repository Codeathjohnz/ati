<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DocumentSubmission;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\CompetencyGapAnalysisService;

class DashboardController extends Controller
{
    /**
     * Real-time training attendance and document compliance statistics
     * (REQ004). Everything here is a live aggregate query against MySQL —
     * no hardcoded figures.
     */
    public function index()
    {
        $totalTrainees = TraineeProfile::count();
        $totalPrograms = TrainingProgram::count();
        $totalAttendances = TrainingHistory::count();

        $documentTotals = DocumentSubmission::selectRaw('submitted, COUNT(*) as total')
            ->groupBy('submitted')
            ->pluck('total', 'submitted');

        $submittedCount = (int) ($documentTotals[1] ?? 0);
        $missingCount = (int) ($documentTotals[0] ?? 0);
        $totalDocuments = $submittedCount + $missingCount;

        // Grouped in PHP, not via a raw GROUP BY on the chain_levels JSON
        // column (MySQL/SQLite JSON aggregation syntax differs) — a single
        // attendance can now cover several levels at once, and each one it
        // covers counts toward that level's total. One pass over every row
        // also builds, per trainee, the union of every level they've ever
        // been credited with — reused below for the per-level and
        // per-province "no gaps" aggregates instead of three separate
        // raw-SQL queries against a column that's no longer a plain scalar.
        $trainingsByChainLevel = collect(TrainingProgram::CHAIN_LEVELS)->mapWithKeys(fn ($level) => [$level => 0]);
        $traineeLevelSets = [];

        TrainingHistory::select('trainee_id', 'chain_levels')->get()->each(function ($row) use (&$trainingsByChainLevel, &$traineeLevelSets) {
            foreach ($row->chain_levels ?? [] as $level) {
                $trainingsByChainLevel[$level] = ($trainingsByChainLevel[$level] ?? 0) + 1;
                $traineeLevelSets[$row->trainee_id][$level] = true;
            }
        });

        $trainingsByStatus = TrainingProgram::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $traineesBySex = TraineeProfile::selectRaw('sex, COUNT(*) as total')->groupBy('sex')->pluck('total', 'sex');

        $usersByRole = User::selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');

        $recentTrainees = TraineeProfile::orderByDesc('created_at')->limit(5)->get(['id', 'first_name', 'last_name', 'created_at']);

        // Completed vs. gap per chain level, across the whole trainee population —
        // the same rule as CompetencyGapAnalysisService (a trainee "completes" a
        // level the moment they have one training_history row tagged with it),
        // aggregated institution-wide instead of per trainee.
        // Per trainee, through CompetencyGapAnalysisService itself, so the
        // dashboard follows the same competency standards as every other
        // view: a level only counts for a trainee whose commodities require it.
        $gapService = app(CompetencyGapAnalysisService::class);
        $summaries = TraineeProfile::with('trainingHistory.trainingProgram')->get()
            ->mapWithKeys(fn (TraineeProfile $t) => [$t->id => $gapService->summarize($t)]);

        $competencyGapCoverage = collect(TrainingProgram::CHAIN_LEVELS)->map(function (string $level) use ($summaries) {
            $rows = $summaries->map(fn ($s) => collect($s['chain_levels'])->firstWhere('chain_level', $level));

            return [
                'chain_level' => $level,
                'completed' => $rows->filter(fn ($r) => $r['required'] && $r['completed'])->count(),
                'gap' => $rows->filter(fn ($r) => $r['required'] && ! $r['completed'])->count(),
                'not_required' => $rows->filter(fn ($r) => ! $r['required'])->count(),
            ];
        })->values();

        // Training attendances recorded per month, most recent 6 months —
        // zero-filled so months with no activity still appear on the trend.
        // Grouped in PHP rather than via a MySQL-only DATE_FORMAT() so this
        // also works against the SQLite database the test suite runs on.
        $sixMonthsAgo = now()->subMonths(5)->startOfMonth();
        $attendanceCounts = TrainingHistory::where('date_attended', '>=', $sixMonthsAgo->toDateString())
            ->pluck('date_attended')
            ->countBy(fn ($date) => $date->format('Y-m'));

        $attendanceTrend = collect(range(0, 5))->map(function (int $offset) use ($sixMonthsAgo, $attendanceCounts) {
            $month = $sixMonthsAgo->copy()->addMonths($offset);

            return [
                'month' => $month->format('M Y'),
                'total' => (int) ($attendanceCounts[$month->format('Y-m')] ?? 0),
            ];
        })->values();

        $traineesByProvince = TraineeProfile::selectRaw('province, COUNT(*) as total')
            ->groupBy('province')
            ->pluck('total', 'province');

        // Per province: how many trainees have a training_history row for
        // all 5 chain levels — the same "no gaps" rule as
        // CompetencyGapAnalysisService::summarize(), aggregated per province
        // instead of per trainee. Computed in PHP against $traineeLevelSets
        // (built above) rather than a raw correlated subquery, since
        // "distinct levels per trainee" is no longer a single-column count
        // once a row can carry several levels at once.
        $provinceCompletionRanking = TraineeProfile::query()
            ->select('id', 'province')
            ->get()
            ->groupBy('province')
            ->map(function ($trainees, $province) use ($summaries) {
                $total = $trainees->count();
                // "No gaps" = every required chain level complete (CompetencyGapAnalysisService::summarize()).
                $completed = $trainees->filter(fn ($t) => isset($summaries[$t->id]) && ! $summaries[$t->id]['has_gaps'])->count();

                return [
                    'province' => $province,
                    'total_trainees' => $total,
                    'completed_trainees' => $completed,
                    'completion_rate' => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('completion_rate')
            ->values();

        return response()->json([
            'training_progress' => $this->trainingProgress(),
            'total_trainees' => $totalTrainees,
            'total_training_programs' => $totalPrograms,
            'total_attendances' => $totalAttendances,
            'document_compliance' => [
                'submitted' => $submittedCount,
                'missing' => $missingCount,
                'submission_rate' => $totalDocuments > 0 ? round(($submittedCount / $totalDocuments) * 100, 1) : 0,
            ],
            'trainings_by_chain_level' => $trainingsByChainLevel,
            'trainings_by_status' => $trainingsByStatus,
            'trainees_by_sex' => $traineesBySex,
            'users_by_role' => $usersByRole,
            'recent_trainees' => $recentTrainees,
            'competency_gap_coverage' => $competencyGapCoverage,
            'attendance_trend' => $attendanceTrend,
            'trainees_by_province' => $traineesByProvince,
            'province_completion_ranking' => $provinceCompletionRanking,
        ]);
    }

    /**
     * Analytics on the portal's own attendance records (imported paper-era
     * records excluded): how many participants Finished vs are Incomplete,
     * document compliance per record, and attendance hours / absences.
     */
    private function trainingProgress(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('dashboard.training_progress', now()->addMinutes(5), function () {
            $progress = app(\App\Services\TrainingProgressService::class);
            $rows = TrainingProgram::query()
                ->whereHas('trainingHistory', fn ($q) => $q->where('is_historical', false)
                    ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '<>', 'rp_evaluation_dataset')))
                ->get()
                ->flatMap(fn ($p) => $progress->forProgram($p))
                ->where('imported', false)
                ->values();
            $tracked = $rows->filter(fn ($r) => $r['attendance']['tracked']);
            $missingReasons = $rows->flatMap(fn ($r) => collect($r['missing'])->map(fn ($m) => trim(strtok($m, ':')) === 'Attendance' ? 'Attendance hours' : (str_starts_with($m, 'Documents') ? 'Documents not approved' : $m)))
                ->map(fn ($m) => preg_replace('/^(.*) not (taken|submitted)$/', '$1 not $2', $m))
                ->countBy()->sortDesc()->take(6)->map(fn ($n, $k) => ['label' => $k, 'total' => $n])->values();

            return [
                'records' => $rows->count(),
                'finished' => $rows->where('status', 'Finished')->count(),
                'incomplete' => $rows->where('status', 'Incomplete')->count(),
                'documents_passed' => $rows->where('documents.status', 'Passed')->count(),
                'documents_incomplete' => $rows->where('documents.status', '!=', 'Passed')->count(),
                'attendance_tracked' => $tracked->count(),
                'average_hours' => $tracked->isEmpty() ? null : round($tracked->avg('attendance.hours_attended'), 1),
                'total_absences' => $tracked->sum('attendance.absences'),
                'missing_time_out' => $tracked->sum('attendance.missing_time_out'),
                'attendance_complete' => $tracked->filter(fn ($r) => $r['attendance']['complete'])->count(),
                'top_missing' => $missingReasons,
            ];
        });
    }
}
