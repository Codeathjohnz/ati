<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingRegistration extends Model
{
    use HasFactory;

    protected $fillable = [
        'trainee_id',
        'training_program_id',
        'registered_at',
        'status',
        'added_by',
    ];

    /** In the training's list of participants. */
    public const STATUS_SELECTED = 'selected';

    /** Joined after the participant limit was reached; the officer may select them later. */
    public const STATUS_WAITLISTED = 'waitlisted';

    protected $casts = [
        'registered_at' => 'datetime',
    ];

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(TraineeProfile::class, 'trainee_id');
    }

    public function trainingProgram(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class);
    }
}
