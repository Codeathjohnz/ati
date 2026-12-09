<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RpEvaluation;
use App\Models\TrainingEvaluation;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Support\EvaluationForms;
use Illuminate\Http\Request;

/**
 * The evaluation-form checklist: which of the four ATI forms a training's
 * participants must fill, the trainee screens for the three generic forms
 * (the RP evaluation has RpEvaluationController), and the officer's view of
 * who has submitted what, with averages and comments.
 */
class TrainingEvaluationController extends Controller
{
    /** Form definitions (titles, fields, scales) for the frontend to render. */
    public function forms()
    {
        return response()->json(['data' => array_values(EvaluationForms::all())]);
    }

    /** Trainee: the forms this training requires and which they've submitted. */
    public function mine(Request $request, TrainingHistory $trainingHistory)
    {
        $this->authorizeOwnHistory($request, $trainingHistory);

        return response()->json(['data' => $trainingHistory->load('trainingProgram', 'rpEvaluations', 'evaluations')->evaluationStatus()]);
    }

    /** Trainee: their answers to one form, or null if not yet submitted. */
    public function show(Request $request, TrainingHistory $trainingHistory, string $form)
    {
        $this->authorizeOwnHistory($request, $trainingHistory);
        abort_unless(EvaluationForms::isGeneric($form), 404, 'Unknown evaluation form.');

        $answers = $trainingHistory->evaluations()->where('form', $form)->first();

        return response()->json(['data' => $answers ? [
            'form' => $answers->form,
            'answers' => $answers->answers,
            'submitted_at' => $answers->created_at?->toIso8601String(),
        ] : null]);
    }

    /** Trainee: submit one form (once). */
    public function store(Request $request, TrainingHistory $trainingHistory, string $form)
    {
        $this->authorizeOwnHistory($request, $trainingHistory);
        abort_unless(EvaluationForms::isGeneric($form), 404, 'Unknown evaluation form.');

        $required = $trainingHistory->trainingProgram?->requiredEvaluations() ?? EvaluationForms::DEFAULT_REQUIRED;
        abort_unless(in_array($form, $required, true), 422, 'This training does not ask for that form.');

        if ($trainingHistory->evaluations()->where('form', $form)->exists()) {
            abort(422, 'You have already submitted this form.');
        }

        $validated = $request->validate(EvaluationForms::rules($form));

        $evaluation = TrainingEvaluation::create([
            'trainee_id' => $trainingHistory->trainee_id,
            'training_history_id' => $trainingHistory->id,
            'form' => $form,
            'answers' => EvaluationForms::clean($form, $validated['answers']),
        ]);
        app(\App\Services\DigitalDocumentService::class)->sync($trainingHistory->fresh());

        return response()->json(['data' => [
            'form' => $evaluation->form,
            'answers' => $evaluation->answers,
            'submitted_at' => $evaluation->created_at?->toIso8601String(),
        ]], 201);
    }

    /**
     * Officer: for each participant, which required forms they've submitted;
     * for each form, how many responded, the average per rating item and the
     * written answers.
     */
    public function summary(TrainingProgram $trainingProgram)
    {
        $required = $trainingProgram->requiredEvaluations();

        $histories = $trainingProgram->trainingHistory()
            ->with(['trainee', 'rpEvaluations', 'evaluations', 'trainingProgram'])
            ->get()
            ->sortBy(fn ($h) => strtolower($h->trainee?->last_name.' '.$h->trainee?->first_name))
            ->values();

        $histories = $histories->sortBy(fn ($h) => $h->source === 'rp_evaluation_dataset' ? 1 : 0)->values(); // online participants first

        $participants = $histories->map(fn (TrainingHistory $h) => [
            'training_history_id' => $h->id,
            'trainee_id' => $h->trainee_id,
            'name' => $h->trainee?->full_name,
            'imported' => $h->source === 'rp_evaluation_dataset',
            'forms' => collect($h->evaluationStatus())->mapWithKeys(fn ($s) => [$s['code'] => $s['submitted']])->all(),
        ]);

        // Imported participants evaluated on paper (the RP evaluation dataset)
        // and have no login — count only those who can submit online.
        $online = $histories->reject(fn ($h) => $h->source === 'rp_evaluation_dataset');

        $forms = collect($required)->map(function (string $code) use ($histories, $online, $trainingProgram) {
            $def = EvaluationForms::get($code);
            $total = $online->count();

            if ($code === EvaluationForms::RP) {
                $rows = $online->flatMap(fn ($h) => $h->rpEvaluations);
                $rpResult = fn ($evals) => [
                    'ratings' => collect(RpEvaluation::LIKERT_CRITERIA)->map(fn ($label, $key) => [
                        'label' => $label,
                        'average' => $this->avg($evals->pluck($key)),
                    ])->values()->all(),
                    'texts' => array_values(array_filter([
                        $this->texts('What did you like about the resource person?', $evals->pluck('liked_about_rp')),
                        $this->texts('What did you not like about the resource person?', $evals->pluck('disliked_about_rp')),
                        $this->texts('Other remarks', $evals->pluck('other_remarks')),
                    ])),
                ];

                // One evaluation per RP: results for each RP on its own.
                $byRp = collect($trainingProgram->resourcePersons())->map(function (string $name) use ($rows, $rpResult) {
                    $evals = $rows->filter(fn ($e) => $e->resource_person !== null && mb_strtolower($e->resource_person) === mb_strtolower($name))->values();

                    return ['name' => $name, 'submitted' => $evals->count(), ...$rpResult($evals)];
                })->values();

                return [
                    'code' => $code,
                    'title' => $def['title'],
                    // Participants who have evaluated every RP.
                    'submitted' => $online->filter(fn ($h) => collect($h->rpEvaluationStatus())->every(fn ($s) => $s['submitted']))->count(),
                    'total' => $total,
                    ...$rpResult($rows),
                    'choices' => [],
                    'by_resource_person' => $byRp->all(),
                ];
            }

            $answers = $online->flatMap(fn ($h) => $h->evaluations->where('form', $code))->pluck('answers');
            $ratings = [];
            $texts = [];
            $choices = [];
            foreach ($def['fields'] as $field) {
                $values = $answers->pluck($field['key']);
                if ($field['type'] === 'likert') {
                    foreach ($field['items'] as $item => $label) {
                        $ratings[] = ['label' => $label, 'average' => $this->avg($values->pluck($item))];
                    }
                } elseif ($field['type'] === 'choice') {
                    $choices[] = [
                        'label' => $field['label'],
                        'counts' => collect($field['options'])->map(fn ($o) => ['option' => $o, 'count' => $values->filter(fn ($v) => $v === $o)->count()])->all(),
                    ];
                } elseif ($t = $this->texts($field['label'], $values)) {
                    $texts[] = $t;
                }
            }

            return [
                'code' => $code,
                'title' => $def['title'],
                'submitted' => $answers->count(),
                'total' => $total,
                'ratings' => $ratings,
                'texts' => $texts,
                'choices' => $choices,
            ];
        })->values();

        return response()->json([
            'required' => $required,
            'participants' => $participants,
            'forms' => $forms,
        ]);
    }

    private function avg($values): ?float
    {
        $numbers = collect($values)->filter(fn ($v) => is_numeric($v));

        return $numbers->isEmpty() ? null : round($numbers->avg(), 2);
    }

    private function texts(string $label, $values): ?array
    {
        $answers = collect($values)->filter(fn ($v) => is_string($v) && trim($v) !== '')->values()->all();

        return $answers ? ['label' => $label, 'answers' => $answers] : null;
    }

    private function authorizeOwnHistory(Request $request, TrainingHistory $trainingHistory): void
    {
        $trainee = $request->user()->traineeProfile;
        abort_unless($trainee && $trainingHistory->trainee_id === $trainee->id, 403, 'Forbidden.');
    }
}
