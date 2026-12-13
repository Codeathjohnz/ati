<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingProgramResource;
use App\Http\Resources\TrainingRegistrationResource;
use App\Models\ActivityLog;
use App\Models\TraineeProfile;
use App\Models\TrainingConfirmation;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use Illuminate\Http\Request;

class TrainingRegistrationController extends Controller
{
    private function resolveOwnTrainee(Request $request): TraineeProfile
    {
        $trainee = $request->user()->traineeProfile;
        abort_unless($trainee, 404, 'No trainee profile linked to this account.');

        return $trainee;
    }

    /**
     * Trainee: every training an officer has posted as open for
     * registration, each flagged with whether this trainee has already
     * registered for it.
     */
    public function posted(Request $request)
    {
        $trainee = $this->resolveOwnTrainee($request);

        $registeredIds = TrainingRegistration::where('trainee_id', $trainee->id)->pluck('training_program_id');

        $trainings = TrainingProgram::where('is_posted', true)
            ->orderBy('start_date')
            ->get();

        return response()->json([
            'data' => $trainings->map(fn (TrainingProgram $program) => [
                ...(new TrainingProgramResource($program))->toArray($request),
                'is_registered' => $registeredIds->contains($program->id),
            ])->values(),
        ]);
    }

    /**
     * Trainee: every upcoming or ongoing training from every Project Officer
     * — not just the one whose QR code they signed up through — each flagged
     * with whether this trainee is already on its master list.
     */
    public function upcoming(Request $request)
    {
        $trainee = $this->resolveOwnTrainee($request);
        $registeredAt = TrainingRegistration::where('trainee_id', $trainee->id)->pluck('registered_at', 'training_program_id');

        $trainings = TrainingProgram::with('creator:id,name')
            ->withCount('registrations')
            ->whereIn('status', TrainingProgram::JOINABLE_STATUSES)
            ->where(fn ($q) => $q->whereDate('end_date', '>=', today())
                ->orWhere(fn ($q) => $q->whereNull('end_date')->whereDate('start_date', '>=', today()->subDay())))
            ->orderBy('start_date')
            ->get();

        return response()->json([
            'data' => $trainings->map(fn (TrainingProgram $program) => [
                ...(new TrainingProgramResource($program))->toArray($request),
                'organizer' => $program->creator?->name,
                'is_registered' => $registeredAt->has($program->id),
                'registered_at' => $registeredAt->get($program->id)?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Trainee: join a training — puts them on its master list (what the
     * officer prints for the Resource Person) and marks them confirmed.
     */
    public function register(Request $request, TrainingProgram $trainingProgram)
    {
        abort_if($trainingProgram->status === 'cancelled', 422, 'This training has been cancelled.');
        abort_unless(
            $trainingProgram->is_posted || in_array($trainingProgram->status, TrainingProgram::JOINABLE_STATUSES, true),
            422,
            'This training is no longer open for joining.'
        );

        $trainee = $this->resolveOwnTrainee($request);

        $registration = TrainingRegistration::firstOrCreate(
            ['trainee_id' => $trainee->id, 'training_program_id' => $trainingProgram->id],
            ['registered_at' => now(), 'status' => $trainingProgram->newRegistrationStatus()]
        );

        TrainingConfirmation::updateOrCreate(
            ['trainee_id' => $trainee->id, 'training_program_id' => $trainingProgram->id],
            ['status' => TrainingConfirmation::STATUS_CONFIRMED, 'confirmed_at' => now()]
        );

        ActivityLog::record(
            $request->user()->id,
            'training_registration.created',
            'TrainingProgram',
            $trainingProgram->id,
            "{$trainee->full_name} registered for \"{$trainingProgram->name}\"."
        );

        return new TrainingRegistrationResource($registration);
    }

    /** Trainee: withdraw a registration they no longer want. */
    public function withdraw(Request $request, TrainingProgram $trainingProgram)
    {
        $trainee = $this->resolveOwnTrainee($request);

        TrainingRegistration::where('trainee_id', $trainee->id)
            ->where('training_program_id', $trainingProgram->id)
            ->delete();

        TrainingConfirmation::where('trainee_id', $trainee->id)
            ->where('training_program_id', $trainingProgram->id)
            ->update(['status' => TrainingConfirmation::STATUS_DECLINED, 'confirmed_at' => now()]);

        ActivityLog::record(
            $request->user()->id,
            'training_registration.withdrawn',
            'TrainingProgram',
            $trainingProgram->id,
            "{$trainee->full_name} withdrew their registration for \"{$trainingProgram->name}\"."
        );

        return response()->json(['message' => 'Registration withdrawn.']);
    }

    /** Officer/Admin: who has registered for a given training. */
    public function forTrainingProgram(TrainingProgram $trainingProgram)
    {
        $registrations = TrainingRegistration::with('trainee')
            ->where('training_program_id', $trainingProgram->id)
            ->orderBy('registered_at')
            ->get();

        return TrainingRegistrationResource::collection($registrations);
    }
}
