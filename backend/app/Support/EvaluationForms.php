<?php

namespace App\Support;

/**
 * The four ATI evaluation forms a Project Officer can require participants
 * to fill for a training (C:\erl\eval). Not every activity needs every form,
 * so each training program keeps a checklist (`required_evaluations`).
 *
 * The Resource Person Evaluation Form has its own table and screen
 * (RpEvaluation, Phase 5). The other three are described here field by
 * field, so one definition drives validation, the trainee's form, and the
 * officer's summary — wording follows the paper forms.
 *
 * Field types:
 *  - text:   free text (textarea)
 *  - choice: pick one of `options`
 *  - likert: a 1–5 rating for each of `items` (key => label); `optional_items`
 *            may be answered "N/A" (e.g. accommodation when there was none)
 */
class EvaluationForms
{
    public const LEARNINGS = 'learnings_insights';

    public const FEEDBACK = 'participant_feedback';

    public const RP = 'rp_evaluation';

    public const OVERALL = 'overall_evaluation';

    /** Checklist order — matches how officers list them. */
    public const CODES = [self::LEARNINGS, self::FEEDBACK, self::RP, self::OVERALL];

    /** What a training requires when the officer hasn't set the checklist (the behaviour before the checklist existed). */
    public const DEFAULT_REQUIRED = [self::RP];

    private const SATISFIED = ['5' => 'Very satisfied', '4' => 'Satisfied', '3' => 'Fair', '2' => 'Unsatisfied', '1' => 'Very unsatisfied'];

    private const EXCELLENT = ['5' => 'Excellent', '4' => 'Very Satisfactory', '3' => 'Satisfactory', '2' => 'Fair', '1' => 'Poor'];

    public static function all(): array
    {
        return [
            self::LEARNINGS => [
                'code' => self::LEARNINGS,
                'title' => 'Expression of Learnings and Insights',
                'form_number' => 'QF-CDMD-42 Rev.00',
                'short' => 'Learnings & Insights',
                'description' => 'What the participant learned and their insights from the training.',
                'fields' => [
                    ['key' => 'learnings', 'type' => 'text', 'label' => 'Learnings', 'required' => true],
                    ['key' => 'insights', 'type' => 'text', 'label' => 'Insights', 'required' => true],
                ],
            ],
            self::FEEDBACK => [
                'code' => self::FEEDBACK,
                'title' => "Participant's Feedback Form",
                'form_number' => 'ATI-QF/PPD-47 Rev.01',
                'short' => 'Feedback Form',
                'description' => 'Form A — for activities other than training: technical briefings, seminars, meetings, workshops, forums.',
                'fields' => [
                    [
                        'key' => 'ratings', 'type' => 'likert', 'required' => true,
                        'label' => 'Part I. Degree of satisfaction',
                        'scale' => self::SATISFIED,
                        'items' => [
                            'objective' => 'Objective',
                            'methodology' => 'Methodology',
                            'content' => 'Content',
                            'resource_speaker' => 'Resource Speaker/Facilitator',
                            'time_allocation' => 'Time allocation',
                            'venue_facilities' => 'Venue and Facilities',
                            'overall' => 'Overall Level of Satisfaction',
                        ],
                    ],
                    ['key' => 'comments', 'type' => 'text', 'label' => 'Part II. Comments and Recommendations', 'required' => false],
                ],
            ],
            self::RP => [
                'code' => self::RP,
                'title' => 'Resource Person Evaluation Form',
                'form_number' => null,
                'short' => 'RP Evaluation',
                'description' => 'Rates the Resource Person per topic and on ten criteria. Feeds the RP rankings.',
                'fields' => [], // its own screen and table (RpEvaluation)
            ],
            self::OVERALL => [
                'code' => self::OVERALL,
                'title' => 'Overall Training/Activity Evaluation Form',
                'form_number' => null,
                'short' => 'Overall Evaluation',
                'description' => 'The whole training: what was useful, its relevance, and satisfaction with content, management, facilities and food.',
                'fields' => [
                    ['key' => 'appreciated', 'type' => 'text', 'label' => '1. What did you appreciate in this training/activity?', 'required' => false],
                    ['key' => 'not_appreciated', 'type' => 'text', 'label' => '2. What did you not appreciate in this training/activity?', 'required' => false],
                    ['key' => 'most_useful', 'type' => 'text', 'label' => '3. Most useful topic/activity to me (at most 3 only)', 'required' => false],
                    ['key' => 'least_useful', 'type' => 'text', 'label' => '4. Least useful topic/activity to me', 'required' => false],
                    [
                        'key' => 'relevance', 'type' => 'choice', 'required' => true,
                        'label' => '5. Relevance of the training/activity',
                        'options' => ['Very relevant', 'Somewhat relevant', 'Not at all relevant'],
                    ],
                    [
                        'key' => 'ratings', 'type' => 'likert', 'required' => true,
                        'label' => '6. Level of satisfaction',
                        'scale' => self::EXCELLENT,
                        'items' => [
                            'expectations' => 'Meeting of your expectations',
                            'objectives' => 'Attainment of the objectives',
                            'content' => 'Course content/topic',
                            'activities' => 'Activities included',
                            'methodologies' => 'Methodologies used',
                            'aids' => 'Instructional/presentation aids',
                            'resource_persons' => 'Choice of resource persons',
                            'duration' => 'Duration of the training',
                            'management_team' => 'Training management team',
                            'facilities' => 'Training facilities and services',
                            'accommodation' => 'Accommodation facilities and services',
                            'food' => 'Quality of food and catering services',
                            'overall' => 'Overall level of satisfaction',
                        ],
                        // Not every training is live-in or catered.
                        'optional_items' => ['accommodation', 'food'],
                        'note' => 'For criteria rated 1 (Poor) and 2 (Fair), please give suggestions for improvement below.',
                    ],
                    ['key' => 'suggestions', 'type' => 'text', 'label' => '7. Suggestions for improvement', 'required' => false],
                    ['key' => 'suggested_trainings', 'type' => 'text', 'label' => '8. Suggested trainings for the future', 'required' => false],
                ],
            ],
        ];
    }

    public static function get(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    /** Forms answered through the generic screen (everything but the RP evaluation). */
    public static function isGeneric(string $code): bool
    {
        return in_array($code, self::CODES, true) && $code !== self::RP;
    }

    /** Laravel validation rules for one generic form's `answers`. */
    public static function rules(string $code): array
    {
        $rules = ['answers' => ['required', 'array']];

        foreach (self::get($code)['fields'] as $field) {
            $base = 'answers.'.$field['key'];
            $required = $field['required'] ? 'required' : 'nullable';

            match ($field['type']) {
                'text' => $rules[$base] = [$required, 'string', 'max:5000'],
                'choice' => $rules[$base] = [$required, 'string', 'in:'.implode(',', $field['options'])],
                'likert' => (function () use (&$rules, $base, $field) {
                    $rules[$base] = ['required', 'array'];
                    foreach ($field['items'] as $item => $label) {
                        $optional = in_array($item, $field['optional_items'] ?? [], true);
                        $rules["$base.$item"] = [$optional ? 'nullable' : 'required', 'integer', 'min:1', 'max:5'];
                    }
                })(),
            };
        }

        return $rules;
    }

    /** Only the keys the form defines, so stray input is never stored. */
    public static function clean(string $code, array $answers): array
    {
        $clean = [];
        foreach (self::get($code)['fields'] as $field) {
            $value = $answers[$field['key']] ?? null;
            if ($field['type'] === 'likert') {
                $value = collect($field['items'])->keys()
                    ->mapWithKeys(fn ($item) => [$item => isset($value[$item]) ? (int) $value[$item] : null])
                    ->all();
            } elseif (is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }
            $clean[$field['key']] = $value;
        }

        return $clean;
    }

    /** Normalize an officer's checklist: known codes only, in checklist order. */
    public static function normalize(?array $codes): array
    {
        if ($codes === null) {
            return self::DEFAULT_REQUIRED;
        }

        return array_values(array_filter(self::CODES, fn ($c) => in_array($c, $codes, true)));
    }
}
