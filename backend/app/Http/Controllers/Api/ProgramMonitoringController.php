<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AttendanceLog;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Services\AttendanceService;
use App\Services\TrainingProgressService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Officer / Admin: monitoring one training — every participant's attendance
 * (morning / afternoon, hours, absences), pre/post-test scores, evaluations,
 * documents and Finished / Incomplete status; plus managing who takes part
 * (add a trainee, select from the waiting list, remove) and closing a session.
 */
class ProgramMonitoringController extends Controller
{
    public function show(TrainingProgram $trainingProgram, TrainingProgressService $progress)
    {
        $participants = $progress->forProgram($trainingProgram);
        $attendedIds = $participants->pluck('trainee.id')->all();

        $registrations = $trainingProgram->registrations()->with('trainee')->orderBy('registered_at')->get();
        $notYet = $registrations->reject(fn ($r) => in_array($r->trainee_id, $attendedIds, true))->map(fn (TrainingRegistration $r) => [
            'registration_id' => $r->id,
            'trainee' => ['id' => $r->trainee_id, 'name' => $r->trainee?->full_name, 'sex' => $r->trainee?->sex, 'city_municipality' => $r->trainee?->city_municipality],
            'status' => $r->status ?? TrainingRegistration::STATUS_SELECTED,
            'registered_at' => $r->registered_at?->toIso8601String(),
            'added_by_officer' => (bool) $r->added_by,
        ])->values();
        $registrationIds = $registrations->keyBy('trainee_id');
        $participants = $participants->map(fn ($p) => [...$p, 'registration_id' => $registrationIds->get($p['trainee']['id'])?->id]);

        $tracked = $participants->where('imported', false);
        $withHours = $tracked->filter(fn ($p) => $p['attendance']['tracked']);
        $avg = fn ($items) => $items->isEmpty() ? null : round($items->avg(), 1);

        return response()->json([
            'program' => [
                'id' => $trainingProgram->id,
                'name' => $trainingProgram->name,
                'tmis_code' => $trainingProgram->tmis_code,
                'start_date' => $trainingProgram->start_date?->toDateString(),
                'end_date' => $trainingProgram->end_date?->toDateString(),
                'venue' => $trainingProgram->venue,
                'status' => $trainingProgram->status,
                'max_participants' => $trainingProgram->max_participants,
                'seats_taken' => $trainingProgram->seatsTaken(),
                'hours_per_session' => $trainingProgram->sessionHours(),
                'required_hours' => $trainingProgram->requiredHours(),
                'scheduled_hours' => $trainingProgram->scheduledHours(),
                'sessions' => $trainingProgram->sessions(),
            ],
            'summary' => [
                'participants' => $participants->count(),
                'finished' => $tracked->where('status', TrainingProgressService::FINISHED)->count(),
                'incomplete' => $tracked->where('status', TrainingProgressService::INCOMPLETE)->count(),
                'not_tracked' => $participants->where('imported', true)->count(),
                'registered_not_attended' => $notYet->where('status', TrainingRegistration::STATUS_SELECTED)->count(),
                'waitlisted' => $notYet->where('status', TrainingRegistration::STATUS_WAITLISTED)->count(),
                'average_hours' => $avg($withHours->pluck('attendance.hours_attended')),
                'total_absences' => $withHours->sum('attendance.absences'),
                'attendance_complete' => $tracked->filter(fn ($p) => $p['attendance']['complete'])->count(),
                'average_pre_test' => $avg($tracked->pluck('tests.pre_test.percentage')->filter(fn ($v) => $v !== null)),
                'average_post_test' => $avg($tracked->pluck('tests.post_test.percentage')->filter(fn ($v) => $v !== null)),
                'documents_passed' => $tracked->where('documents.status', 'Passed')->count(),
            ],
            'participants' => $participants->values(),
            'not_yet_attended' => $notYet,
        ]);
    }

    /** Add a trainee to the training's list of participants. */
    public function addParticipant(Request $request, TrainingProgram $trainingProgram)
    {
        $data = $request->validate(
            ['trainee_id' => ['required', 'integer', Rule::exists('trainee_profiles', 'id')]],
            ['trainee_id.required' => 'Choose the trainee to add.', 'trainee_id.exists' => 'That trainee no longer exists.']
        );
        $trainee = TraineeProfile::findOrFail($data['trainee_id']);

        $already = TrainingRegistration::where('training_program_id', $trainingProgram->id)->where('trainee_id', $trainee->id)->exists()
            || TrainingHistory::where('training_program_id', $trainingProgram->id)->where('trainee_id', $trainee->id)->exists();
        abort_if($already, 422, "{$trainee->full_name} is already a participant of this training.");
        abort_if($trainingProgram->isFull(), 422, "This training is full ({$trainingProgram->max_participants} participants). Raise the participant limit or remove someone first.");

        $registration = TrainingRegistration::create([
            'trainee_id' => $trainee->id,
            'training_program_id' => $trainingProgram->id,
            'registered_at' => now(),
            'status' => TrainingRegistration::STATUS_SELECTED,
            'added_by' => $request->user()->id,
        ]);

        ActivityLog::record($request->user()->id, 'training_registration.added', 'TrainingProgram', $trainingProgram->id,
            "Added {$trainee->full_name} as a participant of \"{$trainingProgram->name}\".");

        return response()->json(['message' => "{$trainee->full_name} was added to the training.", 'registration_id' => $registration->id], 201);
    }

    /** Select a waitlisted participant, or move a selected one back to the waiting list. */
    public function updateParticipant(Request $request, TrainingProgram $trainingProgram, TrainingRegistration $registration)
    {
        abort_unless($registration->training_program_id === $trainingProgram->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in([TrainingRegistration::STATUS_SELECTED, TrainingRegistration::STATUS_WAITLISTED])]]);

        if ($data['status'] === TrainingRegistration::STATUS_SELECTED && $registration->status !== TrainingRegistration::STATUS_SELECTED) {
            abort_if($trainingProgram->isFull(), 422, "This training is full ({$trainingProgram->max_participants} participants). Raise the participant limit or remove someone first.");
        }
        $registration->update(['status' => $data['status']]);
        $name = $registration->trainee?->full_name;
        ActivityLog::record($request->user()->id, 'training_registration.'.$data['status'], 'TrainingProgram', $trainingProgram->id,
            ($data['status'] === 'selected' ? 'Selected ' : 'Waitlisted ')."{$name} for \"{$trainingProgram->name}\".");

        return response()->json(['message' => $data['status'] === 'selected' ? "{$name} is now a selected participant." : "{$name} was moved to the waiting list."]);
    }

    /** Remove someone who has not attended yet. */
    public function removeParticipant(Request $request, TrainingProgram $trainingProgram, TrainingRegistration $registration)
    {
        abort_unless($registration->training_program_id === $trainingProgram->id, 404);
        $attended = TrainingHistory::where('training_program_id', $trainingProgram->id)->where('trainee_id', $registration->trainee_id)->exists();
        abort_if($attended, 422, 'This participant has already attended, so their attendance record stays.');

        $name = $registration->trainee?->full_name;
        $registration->delete();
        ActivityLog::record($request->user()->id, 'training_registration.removed', 'TrainingProgram', $trainingProgram->id,
            "Removed {$name} from the participants of \"{$trainingProgram->name}\".");

        return response()->json(['message' => "{$name} was removed from the training."]);
    }

    /**
     * Mark a participant present for one session by hand — for someone who
     * cannot scan the attendance QR (no phone, no account). The officer enters
     * the time in (and time out); the session is labelled "recorded by officer".
     * A session the participant already scanned stays as scanned.
     */
    public function recordAttendance(Request $request, TrainingProgram $trainingProgram, AttendanceService $attendance)
    {
        $tz = config('app.local_timezone', 'Asia/Manila');
        $today = now()->setTimezone($tz)->toDateString();
        $data = $request->validate([
            'trainee_id' => ['required', 'integer', Rule::exists('trainee_profiles', 'id')],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'period' => ['required', Rule::in([AttendanceLog::AM, AttendanceLog::PM])],
            'time_in' => ['required', 'date_format:H:i'],
            'time_out' => ['nullable', 'date_format:H:i', 'after:time_in'],
        ], [
            'date.before_or_equal' => 'Attendance can only be recorded for today or an earlier day.',
            'time_out.after' => 'The time out must be later than the time in.',
            'trainee_id.required' => 'Choose the participant.',
        ]);

        if ($trainingProgram->start_date && $data['date'] < $trainingProgram->start_date->toDateString()) {
            abort(422, 'That day is before the training starts.');
        }
        $morning = $data['period'] === AttendanceLog::AM;
        if ($morning ? $data['time_in'] >= '12:00' : $data['time_in'] < '12:00') {
            abort(422, $morning ? 'A morning time in must be before 12:00 noon.' : 'An afternoon time in must be from 12:00 noon on.');
        }
        $in = Carbon::parse($data['date'].' '.$data['time_in'], $tz);
        $out = $data['time_out'] ? Carbon::parse($data['date'].' '.$data['time_out'], $tz) : null;
        if ($in->isFuture() || $out?->isFuture()) {
            abort(422, 'The time in and time out cannot be later than now.');
        }

        $trainee = TraineeProfile::findOrFail($data['trainee_id']);
        $registration = TrainingRegistration::where('training_program_id', $trainingProgram->id)->where('trainee_id', $trainee->id)->first();
        $history = TrainingHistory::where('training_program_id', $trainingProgram->id)->where('trainee_id', $trainee->id)->first();
        abort_if($registration?->status === TrainingRegistration::STATUS_WAITLISTED && ! $history, 422,
            "{$trainee->full_name} is on the waiting list. Select them as a participant first.");
        abort_if(! $registration && ! $history, 422, "{$trainee->full_name} is not a participant of this training. Add them first.");
        abort_if($history && ($history->source === 'rp_evaluation_dataset' || $history->is_historical), 422,
            'This is an imported record — its attendance was taken on paper.');

        $log = $history ? AttendanceLog::where('training_history_id', $history->id)->whereDate('session_date', $data['date'])->where('period', $data['period'])->first() : null;
        abort_if($log && $log->time_in_source !== AttendanceLog::SOURCE_OFFICER, 422,
            "{$trainee->full_name} already scanned the QR for this session. Use \"Close session\" to give them a time out.");

        $label = Carbon::parse($data['date'])->format('M j').' '.($morning ? 'morning' : 'afternoon');
        $log = \Illuminate\Support\Facades\DB::transaction(function () use ($history, $log, $trainee, $trainingProgram, $attendance, $data, $request, $in, $out) {
            $history ??= $attendance->record($trainee, $trainingProgram, $data['date'], 'Attendance recorded by the Project Officer.', $request->user()->id);
            $log ??= new AttendanceLog(['training_history_id' => $history->id, 'session_date' => $data['date'], 'period' => $data['period']]);
            $log->fill(['trainee_id' => $trainee->id, 'training_program_id' => $trainingProgram->id,
                'time_in' => $in->copy()->utc(), 'time_in_source' => AttendanceLog::SOURCE_OFFICER,
                'time_out' => $out?->copy()->utc(), 'time_out_source' => $out ? AttendanceLog::SOURCE_OFFICER : null,
                'recorded_by' => $request->user()->id])->save();

            return $log;
        });

        ActivityLog::record($request->user()->id, 'attendance.recorded_by_officer', 'TrainingProgram', $trainingProgram->id,
            "Recorded {$trainee->full_name} present for the {$label} session of \"{$trainingProgram->name}\" ({$data['time_in']}–".($data['time_out'] ?? 'no time out').').');

        return response()->json(['message' => "{$trainee->full_name} is marked present for the {$label} session.", 'log_id' => $log->id]);
    }

    /** Undo a session the officer recorded by hand (QR scans cannot be removed). */
    public function removeAttendance(Request $request, TrainingProgram $trainingProgram, AttendanceLog $attendanceLog)
    {
        abort_unless($attendanceLog->training_program_id === $trainingProgram->id, 404);
        abort_unless($attendanceLog->time_in_source === AttendanceLog::SOURCE_OFFICER, 422, 'A session the participant scanned with the QR cannot be removed.');

        $name = $attendanceLog->trainee?->full_name;
        $label = $attendanceLog->session_date->format('M j').' '.($attendanceLog->period === AttendanceLog::AM ? 'morning' : 'afternoon');
        $attendanceLog->delete();
        ActivityLog::record($request->user()->id, 'attendance.removed_by_officer', 'TrainingProgram', $trainingProgram->id,
            "Removed the hand-recorded {$label} session of {$name} in \"{$trainingProgram->name}\".");

        return response()->json(['message' => "Removed {$name}'s {$label} session."]);
    }

    /**
     * End a session: everyone still timed in gets a time out at the session's
     * end (12:00 noon or 5:00 PM), or now if that is earlier.
     */
    public function closeSession(Request $request, TrainingProgram $trainingProgram)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'period' => ['required', Rule::in([AttendanceLog::AM, AttendanceLog::PM])],
        ]);
        $tz = config('app.local_timezone', 'Asia/Manila');
        $end = Carbon::parse($data['date'].($data['period'] === AttendanceLog::AM ? ' 12:00' : ' 17:00'), $tz)->utc();
        $at = now()->lt($end) ? now() : $end;

        $count = 0;
        AttendanceLog::where('training_program_id', $trainingProgram->id)
            ->whereDate('session_date', $data['date'])
            ->where('period', $data['period'])
            ->whereNull('time_out')
            ->get()
            ->each(function (AttendanceLog $log) use ($at, &$count) {
                $log->update(['time_out' => $at->gt($log->time_in) ? $at : $log->time_in, 'time_out_source' => 'officer']);
                $count++;
            });

        $label = Carbon::parse($data['date'])->format('M j').' '.($data['period'] === AttendanceLog::AM ? 'morning' : 'afternoon');
        ActivityLog::record($request->user()->id, 'attendance.session_closed', 'TrainingProgram', $trainingProgram->id,
            "Closed the {$label} session of \"{$trainingProgram->name}\" ({$count} timed out).");

        return response()->json(['message' => $count ? "Timed out {$count} participant(s) for the {$label} session." : "Everyone in the {$label} session already has a time out.", 'count' => $count]);
    }
}
