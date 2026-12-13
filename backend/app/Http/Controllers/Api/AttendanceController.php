<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingHistoryResource;
use App\Models\ActivityLog;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Services\AttendanceService;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class AttendanceController extends Controller
{
    /**
     * Officer/Admin: a QR code a trainee can scan on training day to record
     * their own attendance. The payload (program id + expiry) is encrypted
     * with the app key — tamper-proof and self-contained, so verifying it
     * later needs no separate token store. Scanning it with any camera app
     * just opens the frontend's /attend page; no in-app scanner needed.
     */
    public function generateQr(Request $request, TrainingProgram $trainingProgram)
    {
        $hours = min((int) $request->input('hours', 24), 24 * 14);

        $token = Crypt::encryptString(json_encode([
            'training_program_id' => $trainingProgram->id,
            'expires_at' => now()->addHours($hours)->timestamp,
        ]));

        $attendUrl = rtrim(config('app.frontend_url'), '/').'/attend?token='.urlencode($token);

        $qr = (new Builder(writer: new PngWriter(), data: $attendUrl, size: 280, margin: 8))->build();

        return response()->json([
            'qr_data_uri' => $qr->getDataUri(),
            'attend_url' => $attendUrl,
            'expires_at' => now()->addHours($hours)->toIso8601String(),
        ]);
    }

    /** Trainee: redeems a scanned QR code, recording their own attendance. */
    public function scan(Request $request, AttendanceService $attendance)
    {
        $request->validate(['token' => ['required', 'string']]);

        try {
            $payload = json_decode(Crypt::decryptString($request->input('token')), true);
        } catch (\Exception) {
            abort(422, 'This attendance code is invalid.');
        }

        // Registration QR tokens are encrypted with the same key; only a
        // purpose-less (attendance) token may record attendance.
        if (is_array($payload) && isset($payload['purpose'])) {
            abort(422, 'This is a registration code, not an attendance code. Ask your Project Officer for the attendance QR.');
        }

        if (! is_array($payload) || ($payload['expires_at'] ?? 0) < now()->timestamp) {
            abort(422, 'This attendance code has expired. Ask your Project Officer for a new one.');
        }

        $program = TrainingProgram::find($payload['training_program_id'] ?? null);
        abort_unless($program, 404, 'That training program no longer exists.');

        $trainee = $request->user()->traineeProfile;
        abort_unless($trainee, 404, 'No trainee profile linked to this account.');

        $history = TrainingHistory::where('trainee_id', $trainee->id)
            ->where('training_program_id', $program->id)
            ->first();

        if (! $history) {
            $this->ensureSeat($program, $trainee->id);

            $history = $attendance->record($trainee, $program, now()->setTimezone(config('app.local_timezone'))->toDateString(), 'Recorded via QR code attendance.', $request->user()->id);

            ActivityLog::record(
                $request->user()->id,
                'training_history.created',
                'TraineeProfile',
                $trainee->id,
                "{$trainee->full_name} checked in via QR code for \"{$program->name}\"."
            );
        }

        $scan = $attendance->logScan($history);
        $log = $scan['log'];
        $period = $scan['period'] === 'am' ? 'morning' : 'afternoon';
        $message = match ($scan['action']) {
            'time_in' => "Time in recorded for the {$period} session.",
            'time_out' => "Time out recorded for the {$period} session.",
            default => "You already scanned for the {$period} session a moment ago — scan again when you leave to record your time out.",
        };

        return (new TrainingHistoryResource($history->load('trainingProgram')))->additional(['session' => [
            'action' => $scan['action'],
            'period' => $scan['period'],
            'session_date' => $log->session_date->toDateString(),
            'time_in' => $log->time_in->toIso8601String(),
            'time_out' => $log->time_out?->toIso8601String(),
            'message' => $message,
        ]]);
    }

    /**
     * A training with a participant limit admits the participants the officer
     * selected; anyone else only while seats remain.
     */
    private function ensureSeat(TrainingProgram $program, int $traineeId): void
    {
        $registration = TrainingRegistration::where('training_program_id', $program->id)->where('trainee_id', $traineeId)->first();
        if ($registration?->status === TrainingRegistration::STATUS_WAITLISTED) {
            abort(422, 'You are on the waiting list for this training. Please wait for the Project Officer to select you.');
        }
        if (! $registration && $program->isFull()) {
            abort(422, "This training is full ({$program->max_participants} participants). Please ask the Project Officer.");
        }
    }
}
