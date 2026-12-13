<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\RequiredDocument;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Attendance through the training's QR code (the only way it is recorded).
 *
 * The first scan of a training creates the participant's attendance record
 * (training history) and its documents checklist. Every scan also logs the
 * session: each training day has a morning (AM, until 12:00) and an
 * afternoon (PM) session — the first scan in a session is the time in, the
 * next one the time out. A morning still open before 1:00 PM is timed out
 * rather than starting the afternoon, so a scan over lunch closes the morning.
 */
class AttendanceService
{
    /** Scans closer than this to the time in are treated as a repeat, not a time out. */
    public const MIN_MINUTES_BEFORE_TIME_OUT = 5;

    public function record(TraineeProfile $trainee, TrainingProgram $program, string $dateAttended, ?string $remarks, ?int $createdByUserId): TrainingHistory
    {
        return DB::transaction(function () use ($trainee, $program, $dateAttended, $remarks, $createdByUserId) {
            $history = TrainingHistory::create([
                'trainee_id' => $trainee->id,
                'training_program_id' => $program->id,
                'chain_levels' => $program->chain_levels,
                'date_attended' => $dateAttended,
                'remarks' => $remarks,
                'created_by' => $createdByUserId,
            ]);

            $requiredDocuments = RequiredDocument::where('is_active', true)->get();
            foreach ($requiredDocuments as $doc) {
                $history->documentSubmissions()->create([
                    'trainee_id' => $trainee->id,
                    'required_document_id' => $doc->id,
                    'submitted' => false,
                ]);
            }

            app(DigitalDocumentService::class)->sync($history);

            return $history;
        });
    }

    /**
     * Logs a scan as a session time in or time out.
     *
     * @return array{action: string, period: string, log: AttendanceLog}  action: time_in | time_out | repeat
     */
    public function logScan(TrainingHistory $history, ?CarbonInterface $at = null): array
    {
        $at = ($at ?? now())->copy()->utc();
        $local = $at->copy()->setTimezone(config('app.local_timezone', 'Asia/Manila'));
        $date = $local->toDateString();

        return DB::transaction(function () use ($history, $at, $local, $date) {
            $today = AttendanceLog::where('training_history_id', $history->id)
                ->whereDate('session_date', $date)
                ->lockForUpdate()
                ->get()
                ->keyBy('period');

            $am = $today->get(AttendanceLog::AM);
            if ($am && ! $am->time_out && $local->hour < 13) {
                return $this->timeOut($am, $at);
            }

            $period = $local->hour < 12 ? AttendanceLog::AM : AttendanceLog::PM;
            $log = $today->get($period);
            if (! $log) {
                $log = AttendanceLog::create([
                    'training_history_id' => $history->id,
                    'trainee_id' => $history->trainee_id,
                    'training_program_id' => $history->training_program_id,
                    'session_date' => $date,
                    'period' => $period,
                    'time_in' => $at,
                ]);

                return ['action' => 'time_in', 'period' => $period, 'log' => $log];
            }

            return $this->timeOut($log, $at);
        });
    }

    private function timeOut(AttendanceLog $log, CarbonInterface $at): array
    {
        $last = $log->time_out ?? $log->time_in;
        if ($last->diffInMinutes($at) < self::MIN_MINUTES_BEFORE_TIME_OUT) {
            return ['action' => 'repeat', 'period' => $log->period, 'log' => $log];
        }
        $log->update(['time_out' => $at, 'time_out_source' => 'qr']);

        return ['action' => 'time_out', 'period' => $log->period, 'log' => $log];
    }
}
