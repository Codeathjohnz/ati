<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A participant's answers to one evaluation form (see App\Support\EvaluationForms). */
class TrainingEvaluation extends Model
{
    protected $fillable = ['trainee_id', 'training_history_id', 'form', 'answers'];

    protected $casts = ['answers' => 'array'];

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(TraineeProfile::class, 'trainee_id');
    }

    public function trainingHistory(): BelongsTo
    {
        return $this->belongsTo(TrainingHistory::class);
    }
}
