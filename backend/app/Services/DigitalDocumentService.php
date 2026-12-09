<?php

namespace App\Services;

use App\Models\DocumentSubmission;
use App\Models\RequiredDocument;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgramTest;

/**
 * Fills in the documents the system itself already has a record of.
 *
 * For every training: the Attendance Form is completed by the QR check-in,
 * and the Evaluation Form once every form on the evaluation checklist is
 * submitted online — trainees don't upload paper copies of what they
 * already did in the app. (Only ever upgrades a document to approved here;
 * an upload the officer approved is never undone.)
 *
 * For a training set to "digital documents only", every document is
 * completed online and uploads are turned off:
 *
 *  - Attendance Form  — approved by the attendance QR scan.
 *  - Evaluation Form  — approved once every form on the training's
 *                       evaluation checklist is submitted online.
 *  - Information Form — approved once the trainee's profile has its key
 *                       details.
 *  - Pre-/Post-Test   — taken online (approved by TraineeTestController);
 *                       approved here only when the training has no
 *                       published test of that type.
 *  - Re-Entry Plan    — filled in online; the Project Officer reviews it.
 */
class DigitalDocumentService
{
    /** Profile details the Information Form needs (column => label). */
    public const PROFILE_FIELDS = [
        'sex' => 'Sex',
        'birthdate' => 'Birthdate',
        'contact_number' => 'Contact number',
        'city_municipality' => 'City/Municipality',
        'province' => 'Province',
        'educational_level' => 'Educational level',
    ];

    /** @return string[] labels of the profile details still missing */
    public function missingProfileFields(?TraineeProfile $trainee): array
    {
        if (! $trainee) {
            return array_values(self::PROFILE_FIELDS);
        }

        return collect(self::PROFILE_FIELDS)
            ->filter(fn ($label, $field) => blank($trainee->{$field}))
            ->values()
            ->all();
    }

    public function sync(TrainingHistory $history): void
    {
        // Attendance imported from the old datasets predates document tracking.
        if ($history->source === 'rp_evaluation_dataset') {
            return;
        }
        $history->loadMissing('trainingProgram', 'trainee', 'rpEvaluations', 'evaluations');
        $digital = (bool) $history->trainingProgram?->digital_documents;

        foreach (RequiredDocument::where('is_active', true)->get() as $doc) {
            if (! $digital && ! in_array($doc->code, ['attendance_sheet', 'evaluation_form'], true)) {
                continue;
            }
            $state = match ($doc->code) {
                'attendance_sheet' => [true, str_contains((string) $history->remarks, 'QR') ? 'Recorded by the attendance QR scan.' : 'Attendance recorded in the system.'],
                'evaluation_form' => $this->evaluationState($history),
                'information_sheet' => $this->informationState($history),
                'pre_test' => $this->noTestState($history, TrainingProgramTest::TYPE_PRE, 'pre-test'),
                'post_test' => $this->noTestState($history, TrainingProgramTest::TYPE_POST, 'post-test'),
                default => null, // Re-Entry Plan: filled online and reviewed by the officer.
            };
            if ($state === null) {
                continue;
            }

            [$done, $remarks] = $state;
            $submission = DocumentSubmission::firstOrNew([
                'trainee_id' => $history->trainee_id,
                'training_history_id' => $history->id,
                'required_document_id' => $doc->id,
            ]);
            // Outside digital-only mode: only complete it, and leave an already-approved one alone.
            if (! $digital && (! $done || $submission->review_status === DocumentSubmission::REVIEW_APPROVED)) {
                continue;
            }
            $submission->fill([
                'submitted' => $done,
                'review_status' => $done ? DocumentSubmission::REVIEW_APPROVED : DocumentSubmission::REVIEW_PENDING,
                'date_submitted' => $done ? ($submission->date_submitted ?? $history->date_attended ?? now()) : null,
                'remarks' => $remarks,
            ]);
            if ($submission->isDirty()) {
                $submission->save();
            }
        }
    }

    /** Re-sync every attendance of a training (e.g. after the switch is turned on). */
    public function syncProgram(int $trainingProgramId): void
    {
        TrainingHistory::where('training_program_id', $trainingProgramId)->get()->each(fn ($h) => $this->sync($h));
    }

    private function evaluationState(TrainingHistory $history): array
    {
        $forms = collect($history->evaluationStatus());
        if ($forms->isEmpty()) {
            return [true, 'This training has no evaluation forms to fill.'];
        }
        $done = $forms->where('submitted', true)->count();

        return $done === $forms->count()
            ? [true, 'All evaluation forms submitted online.']
            : [false, "{$done} of {$forms->count()} evaluation forms submitted online."];
    }

    private function informationState(TrainingHistory $history): array
    {
        $missing = $this->missingProfileFields($history->trainee);

        return $missing === []
            ? [true, 'Taken from your trainee profile.']
            : [false, 'Missing in the profile: '.implode(', ', $missing).'.'];
    }

    /** Null (leave it to the online test) when a test is published; otherwise nothing to take. */
    private function noTestState(TrainingHistory $history, string $type, string $label): ?array
    {
        $published = TrainingProgramTest::where('training_program_id', $history->training_program_id)
            ->where('type', $type)->where('is_published', true)->exists();

        return $published ? null : [true, "This training has no online {$label}."];
    }
}
