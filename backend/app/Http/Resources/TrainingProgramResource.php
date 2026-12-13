<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'tmis_code' => $this->tmis_code,
            'description' => $this->description,
            'resource_person_name' => $this->resource_person_name,
            'resource_persons' => $this->resourcePersons(),
            'topics' => $this->topics,
            'required_evaluations' => $this->requiredEvaluations(),
            'digital_documents' => (bool) $this->digital_documents,
            'chain_levels' => $this->chain_levels,
            'training_course_id' => $this->training_course_id,
            'training_course' => $this->whenLoaded('trainingCourse', fn () => $this->trainingCourse ? [
                'id' => $this->trainingCourse->id,
                'name' => $this->trainingCourse->name,
                'chain_level' => $this->trainingCourse->chain_level,
                'is_required' => $this->trainingCourse->is_required,
                'commodity' => $this->trainingCourse->commodity?->name,
            ] : null),
            'venue' => $this->venue,
            'max_participants' => $this->max_participants,
            'hours_per_session' => (float) ($this->hours_per_session ?: 4),
            'required_hours' => $this->required_hours !== null ? (float) $this->required_hours : null,
            'scheduled_hours' => $this->scheduledHours(),
            'session_count' => count($this->sessions()),
            'poster_url' => $this->poster_url,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->status,
            'is_posted' => (bool) $this->is_posted,
            'created_by' => $this->created_by,
            // Populated via withCount()/loadCount() as `training_history_count`
            // (a plain integer attribute) rather than the relation itself —
            // relationLoaded() would never be true here.
            'attendee_count' => $this->when(
                isset($this->training_history_count) || $this->relationLoaded('trainingHistory'),
                fn () => $this->training_history_count ?? $this->trainingHistory->count()
            ),
            'registration_count' => $this->when(
                isset($this->registrations_count) || $this->relationLoaded('registrations'),
                fn () => $this->registrations_count ?? $this->registrations->count()
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
