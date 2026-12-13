<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AttendanceLog;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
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
