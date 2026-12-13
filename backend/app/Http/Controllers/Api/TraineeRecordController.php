<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentSubmission;
use App\Models\RequiredDocument;
use App\Models\TrainingHistory;
use App\Services\DigitalDocumentService;
use Illuminate\Http\Request;

/**
 * Trainee: what the system itself recorded for one training — the QR
 * check-in, the evaluation forms, the profile behind the Information Form —
 * and the Re-Entry Plan filled in online.
 */
class TraineeRecordController extends Controller
{
    /** The Re-Entry Plan's questions (key => label). */
    public const RE_ENTRY_FIELDS = [
        'goals' => 'What do you plan to apply from this training?',
        'action_steps' => 'What specific steps will you take?',
        'timeline' => 'When will you carry them out?',
        'resources_needed' => 'What resources or support will you need?',
        'expected_results' => 'What results do you expect?',
    ];

    public function show(Request $request, TrainingHistory $trainingHistory, DigitalDocumentService $digital)
    {
        $this->authorizeOwn($request, $trainingHistory);
        $trainingHistory->load('trainingProgram', 'trainee', 'rpEvaluations', 'evaluations');
        $trainee = $trainingHistory->trainee;

        return response()->json(['data' => [
            'training_history_id' => $trainingHistory->id,
            'training_program_id' => $trainingHistory->training_program_id,
            'training_program_name' => $trainingHistory->trainingProgram?->name,
            'digital_documents' => (bool) $trainingHistory->trainingProgram?->digital_documents,
            'attendance' => [
                'date_attended' => $trainingHistory->date_attended?->toDateString(),
                'recorded_at' => $trainingHistory->created_at?->toIso8601String(),
                'via_qr' => str_contains((string) $trainingHistory->remarks, 'QR'),
                'venue' => $trainingHistory->trainingProgram?->venue,
                // Morning / afternoon time in and out, hours and absences.
                ...app(\App\Services\TrainingProgressService::class)->attendance($trainingHistory, $trainingHistory->trainingProgram),
            ],
            'progress' => collect(app(\App\Services\TrainingProgressService::class)->forHistory($trainingHistory))->only(['status', 'missing', 'tests'])->all(),
            'evaluation_forms' => $trainingHistory->evaluationStatus(),
            'profile' => collect(DigitalDocumentService::PROFILE_FIELDS)->map(fn ($label, $field) => [
                'field' => $field,
                'label' => $label,
                'value' => $trainee?->{$field} instanceof \DateTimeInterface ? $trainee->{$field}->format('Y-m-d') : $trainee?->{$field},
            ])->values(),
            'profile_missing' => $digital->missingProfileFields($trainee),
            're_entry_plan' => $this->plan($trainingHistory),
        ]]);
    }

    public function reEntryPlan(Request $request, TrainingHistory $trainingHistory)
    {
        $this->authorizeOwn($request, $trainingHistory);

        return response()->json(['data' => $this->plan($trainingHistory), 'questions' => self::RE_ENTRY_FIELDS]);
    }

    public function submitReEntryPlan(Request $request, TrainingHistory $trainingHistory)
    {
        $this->authorizeOwn($request, $trainingHistory);
        $document = RequiredDocument::where('code', 're_entry_plan')->firstOrFail();
        $existing = DocumentSubmission::where('training_history_id', $trainingHistory->id)->where('required_document_id', $document->id)->first();
        abort_if($existing?->review_status === DocumentSubmission::REVIEW_APPROVED, 422, 'Your Re-Entry Plan has already been approved.');

        $rules = collect(self::RE_ENTRY_FIELDS)->mapWithKeys(fn ($label, $key) => ["answers.$key" => ['required', 'string', 'max:3000']])->all();
        $validated = $request->validate(['answers' => ['required', 'array']] + $rules);

        DocumentSubmission::updateOrCreate(
            ['trainee_id' => $trainingHistory->trainee_id, 'training_history_id' => $trainingHistory->id, 'required_document_id' => $document->id],
            [
                'answers' => collect(self::RE_ENTRY_FIELDS)->keys()->mapWithKeys(fn ($k) => [$k => trim($validated['answers'][$k])])->all(),
                'submitted' => true,
                'date_submitted' => now()->toDateString(),
                'review_status' => DocumentSubmission::REVIEW_PENDING,
                'remarks' => 'Filled in online.',
                'updated_by' => $request->user()->id,
            ]
        );

        return response()->json(['data' => $this->plan($trainingHistory)], 201);
    }

    private function plan(TrainingHistory $history): array
    {
        $submission = DocumentSubmission::where('training_history_id', $history->id)
            ->whereHas('requiredDocument', fn ($q) => $q->where('code', 're_entry_plan'))
            ->first();

        return [
            'answers' => $submission?->answers,
            // Submitted either online (answers) or as an uploaded file.
            'submitted' => (bool) $submission?->submitted,
            'uploaded' => (bool) $submission?->attachment_path,
            'review_status' => $submission?->review_status,
            'date_submitted' => $submission?->date_submitted?->toDateString(),
            'remarks' => $submission?->remarks,
            'questions' => self::RE_ENTRY_FIELDS,
        ];
    }

    private function authorizeOwn(Request $request, TrainingHistory $history): void
    {
        $trainee = $request->user()->traineeProfile;
        abort_unless($trainee && $history->trainee_id === $trainee->id, 403, 'This training record does not belong to you.');
    }
}
