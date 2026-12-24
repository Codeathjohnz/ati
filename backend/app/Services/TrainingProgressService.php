<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\TraineeTestAttempt;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use Illuminate\Support\Collection;

/**
 * One participant's progress in one training — what the officer monitors and
 * what decides "Finished" vs "Incomplete":
 *
 *   1. Attendance — hours present (time in → time out, per session) must reach
 *      the training's required hours. Absences = sessions already held that the
 *      participant has no time in for.
 *   2. Pre-test and post-test — taken, when the officer published them.
 *   3. Evaluations — every evaluation form the training requires is submitted.
 *   4. Documents — every required document approved (the Document Compliance
 *      status "Passed"; see DocumentComplianceService).
 *
 * Finished = all four met. Anything missing is listed, so "Incomplete" always
 * says why.
 */
class TrainingProgressService
{
    public const FINISHED = 'Finished';

    public const INCOMPLETE = 'Incomplete';

    public const NOT_TRACKED = 'Not Tracked';

    public function __construct(private DocumentComplianceService $compliance)
    {
    }

    /** Progress of every participant of a training (eager-loads what it needs). */
    public function forProgram(TrainingProgram $program): Collection
    {
        $histories = $program->trainingHistory()
            ->with(['trainee', 'trainingProgram', 'attendanceLogs', 'evaluations', 'rpEvaluations'])
            ->get();
        $attempts = $this->attempts($histories->pluck('id')->all());
        $tests = $program->tests()->where('is_published', true)->get()->keyBy('type');

        return $histories->map(fn (TrainingHistory $h) => $this->build($h, $program, $tests, $attempts->get($h->id, collect())))
            // The portal's own participants first, then imported paper-era records; by name within each.
            ->sortBy(fn ($p) => ($p['imported'] ? '1' : '0').mb_strtolower($p['trainee']['name'] ?? ''))
            ->values();
    }

    public function forHistory(TrainingHistory $history): array
    {
        $history->loadMissing(['trainee', 'trainingProgram', 'attendanceLogs', 'evaluations', 'rpEvaluations']);
        $program = $history->trainingProgram;
        $tests = $program->tests()->where('is_published', true)->get()->keyBy('type');

        return $this->build($history, $program, $tests, $this->attempts([$history->id])->get($history->id, collect()));
    }

    /** Attendance alone (sessions, hours, absences) — also shown to the trainee. */
    public function attendance(TrainingHistory $history, TrainingProgram $program): array
    {
        $imported = $history->source === 'rp_evaluation_dataset' || $history->is_historical;
        $logs = $history->attendanceLogs;
        $sessionHours = $program->sessionHours();
        $required = $program->requiredHours();

        if ($imported || $logs->isEmpty()) {
            // Imported records and check-ins from before session tracking have no session log.
            return [
                'tracked' => false,
                'note' => $imported ? 'Imported record — attendance was taken on paper.' : 'Checked in once, before morning/afternoon tracking began.',
                'sessions' => [],
                'sessions_scheduled' => count($program->sessions()),
                'sessions_attended' => null,
                'absences' => null,
                'missing_time_out' => 0,
                'hours_attended' => null,
                'hours_required' => $required,
                'complete' => true,
            ];
        }

        $byKey = $logs->keyBy(fn (AttendanceLog $l) => $l->session_date->toDateString().'|'.$l->period);
        $schedule = collect($program->sessions())->keyBy(fn ($s) => $s['date'].'|'.$s['period']);
        // Sessions logged outside the planned dates still count (e.g. a rescheduled day).
        foreach ($byKey as $key => $log) {
            if (! $schedule->has($key)) {
                $schedule->put($key, ['date' => $log->session_date->toDateString(), 'period' => $log->period]);
            }
        }
        $schedule = $schedule->sortKeys();

        $localNow = now()->setTimezone(config('app.local_timezone', 'Asia/Manila'));
        $sessions = $schedule->map(function ($s, $key) use ($byKey, $sessionHours, $localNow) {
            $log = $byKey->get($key);
            $ended = $s['date'] < $localNow->toDateString()
                || ($s['date'] === $localNow->toDateString() && $localNow->hour >= ($s['period'] === AttendanceLog::AM ? 12 : 17));

            return [
                'date' => $s['date'],
                'period' => $s['period'],
                'time_in' => $log?->time_in?->toIso8601String(),
                'time_out' => $log?->time_out?->toIso8601String(),
                'hours' => $log?->hours($sessionHours),
                // qr = scanned by the participant; officer = recorded by hand by the Project Officer.
                'source' => $log?->time_in_source,
                'log_id' => $log?->id,
                'status' => $log ? ($log->time_out ? 'present' : ($ended ? 'no_time_out' : 'in')) : ($ended ? 'absent' : 'upcoming'),
            ];
        })->values();

        $hours = round($logs->sum(fn (AttendanceLog $l) => $l->hours($sessionHours) ?? 0), 2);

        return [
            'tracked' => true,
            'note' => null,
            'sessions' => $sessions->all(),
            'sessions_scheduled' => $sessions->count(),
            'sessions_attended' => $logs->count(),
            'absences' => $sessions->where('status', 'absent')->count(),
            'missing_time_out' => $sessions->where('status', 'no_time_out')->count(),
            'hours_attended' => $hours,
            'hours_required' => $required,
            'complete' => $hours + 0.001 >= $required,
        ];
    }

    private function build(TrainingHistory $h, TrainingProgram $program, Collection $tests, Collection $attempts): array
    {
        $h->setRelation('trainingProgram', $program);
        $attendance = $this->attendance($h, $program);
        $imported = $h->source === 'rp_evaluation_dataset' || $h->is_historical;

        $testRows = collect(['pre_test', 'post_test'])->mapWithKeys(function ($type) use ($tests, $attempts) {
            $test = $tests->get($type);
            $attempt = $test ? $attempts->firstWhere('training_program_test_id', $test->id) : null;

            return [$type => [
                'published' => (bool) $test,
                'taken' => (bool) $attempt,
                'score' => $attempt?->raw_score,
                'max_score' => $attempt?->max_score,
                'percentage' => $attempt?->percentage !== null ? (float) $attempt->percentage : null,
                'passed' => $attempt ? (bool) $attempt->passed : null,
            ]];
        });
        $pre = $testRows['pre_test']['percentage'];
        $post = $testRows['post_test']['percentage'];

        $evaluations = collect($h->evaluationStatus())->map(fn ($e) => [
            'code' => $e['code'], 'short' => $e['short'], 'submitted' => (bool) $e['submitted'],
        ])->values();

        $documents = $this->compliance->evaluateForTrainingHistory($h);
        $docs = collect($documents['documents']);

        $missing = [];
        if (! $imported) {
            if (! $attendance['complete']) {
                $missing[] = 'Attendance: '.$attendance['hours_attended'].' of '.$attendance['hours_required'].' required hours';
            }
            foreach ($testRows as $type => $t) {
                if ($t['published'] && ! $t['taken']) {
                    $missing[] = ($type === 'pre_test' ? 'Pre-test' : 'Post-test').' not taken';
                }
            }
            foreach ($evaluations->where('submitted', false) as $e) {
                $missing[] = $e['short'].' not submitted';
            }
            if ($documents['overall_status'] !== 'Passed') {
                $pending = $docs->where('review_status', '!=', 'approved')->pluck('name')->all();
                $missing[] = 'Documents not yet approved: '.implode(', ', $pending);
            }
        }

        return [
            'training_history_id' => $h->id,
            'trainee' => [
                'id' => $h->trainee_id,
                'name' => $h->trainee?->full_name,
                'sex' => $h->trainee?->sex,
                'city_municipality' => $h->trainee?->city_municipality,
            ],
            'date_attended' => $h->date_attended?->toDateString(),
            'imported' => $imported,
            'attendance' => $attendance,
            'tests' => $testRows->all(),
            'test_gain' => $pre !== null && $post !== null ? round($post - $pre, 1) : null,
            'evaluations' => $evaluations->all(),
            'documents' => [
                'status' => $documents['overall_status'],
                'approved' => $docs->where('review_status', 'approved')->count(),
                'total' => $docs->count(),
                'items' => $docs->map(fn ($d) => ['code' => $d['code'], 'name' => $d['name'], 'review_status' => $d['review_status'], 'submitted' => $d['submitted']])->values()->all(),
            ],
            'status' => $imported ? self::NOT_TRACKED : (empty($missing) ? self::FINISHED : self::INCOMPLETE),
            'missing' => $missing,
        ];
    }

    private function attempts(array $historyIds): Collection
    {
        return TraineeTestAttempt::whereIn('training_history_id', $historyIds)->get()->groupBy('training_history_id');
    }
}
