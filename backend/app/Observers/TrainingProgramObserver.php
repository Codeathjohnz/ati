<?php

namespace App\Observers;

use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use App\Notifications\TrainingAnnounced;
use App\Services\CompetencyGapAnalysisService;
use Illuminate\Support\Facades\Notification;

/**
 * Keeps trainees informed without officers having to do anything extra:
 *  - a training that becomes joinable (created as / switched to upcoming or
 *    ongoing, or newly posted) is announced to every active trainee;
 *  - a date or venue change on a joinable training is sent to the trainees
 *    already registered for it.
 * Historical (imported) and completed/cancelled programs never notify.
 */
class TrainingProgramObserver
{
    public function created(TrainingProgram $program): void
    {
        // Competency standards list each course's next open batch.
        CompetencyGapAnalysisService::forgetStandards();

        if ($this->isJoinable($program)) {
            $this->announceToAllTrainees($program);
        }
    }

    public function deleted(TrainingProgram $program): void
    {
        CompetencyGapAnalysisService::forgetStandards();
    }

    public function updated(TrainingProgram $program): void
    {
        CompetencyGapAnalysisService::forgetStandards();

        if (! $this->isJoinable($program)) {
            return;
        }

        $becameJoinable = ($program->wasChanged('status') && ! in_array($program->getOriginal('status'), TrainingProgram::JOINABLE_STATUSES, true))
            || ($program->wasChanged('is_posted') && $program->is_posted);

        if ($becameJoinable) {
            $this->announceToAllTrainees($program);

            return;
        }

        if ($program->wasChanged(['start_date', 'end_date', 'venue'])) {
            $userIds = TrainingRegistration::where('training_program_id', $program->id)
                ->join('trainee_profiles', 'trainee_profiles.id', '=', 'training_registrations.trainee_id')
                ->whereNotNull('trainee_profiles.user_id')
                ->pluck('trainee_profiles.user_id');

            Notification::send(
                User::whereIn('id', $userIds)->where('is_active', true)->get(),
                new TrainingAnnounced($program, TrainingAnnounced::KIND_CHANGED)
            );
        }
    }

    private function isJoinable(TrainingProgram $program): bool
    {
        return ! $program->is_historical && in_array($program->status, TrainingProgram::JOINABLE_STATUSES, true);
    }

    private function announceToAllTrainees(TrainingProgram $program): void
    {
        User::where('role', User::ROLE_TRAINEE)
            ->where('is_active', true)
            ->chunkById(200, fn ($users) => Notification::send($users, new TrainingAnnounced($program)));
    }
}
