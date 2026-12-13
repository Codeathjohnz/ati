<?php

namespace App\Models;

use App\Models\Concerns\ExcludesHistoricalByDefault;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TrainingHistory extends Model
{
    use HasFactory, ExcludesHistoricalByDefault;

    protected $table = 'training_history';

    protected $fillable = [
        'trainee_id',
        'training_program_id',
        'chain_levels',
        'date_attended',
        'remarks',
        'created_by',
        'is_historical',
        'source',
    ];

    protected $casts = [
        'chain_levels' => 'array',
        'date_attended' => 'date',
        'is_historical' => 'boolean',
    ];

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(TraineeProfile::class, 'trainee_id');
    }

    public function trainingProgram(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function documentSubmissions(): HasMany
    {
        return $this->hasMany(DocumentSubmission::class);
    }

    /** Morning / afternoon time in and time out, one row per session attended. */
    public function attendanceLogs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class)->orderBy('session_date')->orderBy('period');
    }

    /** The first RP evaluation (kept for older callers — a training with several RPs has one per RP). */
    public function rpEvaluation(): HasOne
    {
        return $this->hasOne(RpEvaluation::class)->oldestOfMany();
    }

    /** One RP evaluation per Resource Person of the training. */
    public function rpEvaluations(): HasMany
    {
        return $this->hasMany(RpEvaluation::class);
    }

    /**
     * Each Resource Person of this training and whether this participant has
     * evaluated them: [{name, submitted, submitted_at}]. An evaluation saved
     * before trainings had several RPs (resource_person = null) rated the
     * whole training and counts for every RP.
     */
    public function rpEvaluationStatus(): array
    {
        $names = $this->trainingProgram?->resourcePersons() ?? [];
        $evaluations = $this->rpEvaluations;
        $legacy = $evaluations->firstWhere('resource_person', null);

        if ($names === []) {
            // No RP named on the training: a single evaluation of "the resource person".
            $e = $evaluations->first();

            return [['name' => null, 'submitted' => (bool) $e, 'submitted_at' => $e?->created_at?->toIso8601String()]];
        }

        return collect($names)->map(function (string $name) use ($evaluations, $legacy) {
            $e = $evaluations->first(fn ($x) => $x->resource_person !== null && mb_strtolower($x->resource_person) === mb_strtolower($name)) ?? $legacy;

            return ['name' => $name, 'submitted' => (bool) $e, 'submitted_at' => $e?->created_at?->toIso8601String()];
        })->all();
    }

    /** Answers to the other evaluation forms (Learnings & Insights, Feedback, Overall). */
    public function evaluations(): HasMany
    {
        return $this->hasMany(TrainingEvaluation::class);
    }

    /**
     * Which of the program's required evaluation forms this participant has
     * submitted: [{code, title, short, submitted, submitted_at}], checklist order.
     */
    public function evaluationStatus(): array
    {
        $program = $this->trainingProgram;
        $required = $program ? $program->requiredEvaluations() : \App\Support\EvaluationForms::DEFAULT_REQUIRED;
        $answers = $this->evaluations->keyBy('form');

        return collect($required)->map(function (string $code) use ($answers) {
            $form = \App\Support\EvaluationForms::get($code);

            if ($code === \App\Support\EvaluationForms::RP) {
                // One evaluation per Resource Person — done when every RP is evaluated.
                $rps = $this->rpEvaluationStatus();
                $done = collect($rps)->where('submitted', true);

                return [
                    'code' => $code,
                    'title' => $form['title'],
                    'short' => $form['short'],
                    'submitted' => $done->count() === count($rps),
                    'submitted_at' => $done->count() === count($rps) ? $done->max('submitted_at') : null,
                    'progress' => ['done' => $done->count(), 'total' => count($rps)],
                ];
            }

            $at = $answers->get($code)?->created_at;

            return [
                'code' => $code,
                'title' => $form['title'],
                'short' => $form['short'],
                'submitted' => $at !== null,
                'submitted_at' => $at?->toIso8601String(),
            ];
        })->values()->all();
    }
}
