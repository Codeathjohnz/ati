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
        'max_participants',
        'hours_per_session',
        'required_hours',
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
        'max_participants' => 'integer',
        'hours_per_session' => 'float',
        'required_hours' => 'float',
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

    public function attendanceLogs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class);
    }

    /** Seats in use: selected registrants plus anyone who attended without registering. */
    public function seatsTaken(): int
    {
        $selected = $this->registrations()->where('status', TrainingRegistration::STATUS_SELECTED)->count();
        $unlisted = $this->trainingHistory()
            ->whereNotIn('trainee_id', TrainingRegistration::where('training_program_id', $this->id)->select('trainee_id'))
            ->count();

        return $selected + $unlisted;
    }

    public function isFull(): bool
    {
        return $this->max_participants !== null && $this->max_participants > 0 && $this->seatsTaken() >= $this->max_participants;
    }

    /** Status for a new registration: selected while seats remain, otherwise the waiting list. */
    public function newRegistrationStatus(): string
    {
        return $this->isFull() ? TrainingRegistration::STATUS_WAITLISTED : TrainingRegistration::STATUS_SELECTED;
    }

    /**
     * The training's sessions: a morning and an afternoon for every day from
     * start to end date (at most 31 days).
     *
     * @return array<int, array{date: string, period: string}>
     */
    public function sessions(): array
    {
        if (! $this->start_date) {
            return [];
        }
        $end = $this->end_date && $this->end_date->gte($this->start_date) ? $this->end_date : $this->start_date;
        $sessions = [];
        for ($day = $this->start_date->copy(), $i = 0; $day->lte($end) && $i < 31; $day->addDay(), $i++) {
            $sessions[] = ['date' => $day->toDateString(), 'period' => AttendanceLog::AM];
            $sessions[] = ['date' => $day->toDateString(), 'period' => AttendanceLog::PM];
        }

        return $sessions;
    }

    public function sessionHours(): float
    {
        return (float) ($this->hours_per_session ?: 4);
    }

    /** Hours of the whole schedule (sessions × hours per session). */
    public function scheduledHours(): float
    {
        return count($this->sessions()) * $this->sessionHours();
    }

    /** Hours a participant must attend to complete the training — set by the officer, or the whole schedule. */
    public function requiredHours(): float
    {
        return (float) ($this->required_hours ?: $this->scheduledHours());
    }
}
