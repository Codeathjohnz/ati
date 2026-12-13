<?php

namespace App\Http\Requests;

use App\Models\TrainingProgram;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrainingProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            // Code from ATI's TMIS (a separate system), printed on the certificates. Case is kept as issued.
            'tmis_code' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]*$/'],
            'description' => ['nullable', 'string'],
            'resource_person_name' => ['nullable', 'string', 'max:255'],
            // Several Resource Persons per training, each delivering their own topics.
            'resource_persons' => ['sometimes', 'nullable', 'array', 'max:20'],
            'resource_persons.*' => ['required', 'string', 'max:120'],
            'topics' => ['nullable', 'array'],
            'topics.*.name' => ['required_with:topics', 'string', 'max:255'],
            'topics.*.duration' => ['nullable', 'string', 'max:100'],
            'topics.*.resource_person' => ['nullable', 'string', 'max:120'],
            // Checklist of evaluation forms participants must fill — may be empty.
            'required_evaluations' => ['sometimes', 'array'],
            'required_evaluations.*' => [Rule::in(\App\Support\EvaluationForms::CODES)],
            // Trainees complete every document online — no file uploads.
            'digital_documents' => ['sometimes', 'boolean'],
            // The course this program is a batch of (its commodity's competency standard).
            'training_course_id' => ['nullable', 'integer', 'exists:training_courses,id'],
            // One chain level per training — taken from the course when one is chosen.
            'chain_levels' => ['required_without:training_course_id', 'array', 'size:1'],
            'chain_levels.*' => [Rule::in(TrainingProgram::CHAIN_LEVELS)],
            'venue' => ['nullable', 'string', 'max:200'],
            'max_participants' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'hours_per_session' => ['sometimes', 'numeric', 'min:0.5', 'max:8'],
            'required_hours' => ['nullable', 'numeric', 'min:0.5', 'max:1000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in(TrainingProgram::STATUSES)],
            'is_posted' => ['nullable', 'boolean'],
        ];
    }
}
