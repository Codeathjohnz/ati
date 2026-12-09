<?php

namespace App\Models;

use App\Models\Concerns\ExcludesHistoricalByDefault;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingProgram extends Model
{
    use HasFactory, ExcludesHistoricalByDefault;

    public const CHAIN_LEVELS = [
        'Production', 'Post-Harvest', 'Processing', 'Marketing', 'Consumption',
    ];

    public const STATUSES = ['upcoming', 'ongoing', 'completed', 'cancelled'];

    /** Statuses a trainee can still join (and get notified about). */
    public const JOINABLE_STATUSES = ['upcoming', 'ongoing'];

    protected $fillable = [
        'name',
        'tmis_code',
        'description',
        'resource_person_name',
        'resource_persons',
        'topics',
        'required_evaluations',
        'digital_documents',
        'chain_levels',
        'training_course_id',
        'venue',
        'start_date',
        'end_date',
        'status',
        'is_posted',
        'created_by',
        'is_historical',
    ];

    protected $casts = [
        'chain_levels' => 'array',
        'topics' => 'array',
        'resource_persons' => 'array',
        'required_evaluations' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_posted' => 'boolean',
        'digital_documents' => 'boolean',
        'is_historical' => 'boolean',
    ];

    /** Public URL of the uploaded poster (versioned so a replacement isn't served from cache), or null. */
    public function getPosterUrlAttribute(): ?string
    {
        if (! $this->poster_path) {
            return null;
        }

        return url("/api/v1/training-programs/{$this->id}/poster").'?v='.substr(md5($this->poster_path), 0, 8);
    }

    /**
     * The training's Resource Persons, in order. Falls back to splitting the
     * old "A; B; C" text for a program saved before the list existed.
     */
    public function resourcePersons(): array
    {
        return $this->resource_persons ?: \App\Support\ResourcePersons::split($this->resource_person_name);
    }

    /** The topics a given RP delivers (all topics when the training has a single RP). */
    public function topicsFor(?string $resourcePerson): array
    {
        $topics = collect($this->topics ?? []);
        if (count($this->resourcePersons()) <= 1) {
            return $topics->values()->all();
        }

        return $topics->filter(fn ($t) => mb_strtolower((string) ($t['resource_person'] ?? '')) === mb_strtolower((string) $resourcePerson))->values()->all();
    }

    /** The evaluation forms participants must fill (the officer's checklist), in checklist order. */
    public function requiredEvaluations(): array
    {
        return \App\Support\EvaluationForms::normalize($this->required_evaluations);
    }

    public function trainingCourse(): BelongsTo
    {
        return $this->belongsTo(TrainingCourse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function trainingHistory(): HasMany
    {
        return $this->hasMany(TrainingHistory::class);
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(TrainingConfirmation::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(TrainingRegistration::class);
    }

    public function tests(): HasMany
    {
        return $this->hasMany(TrainingProgramTest::class);
    }
}
