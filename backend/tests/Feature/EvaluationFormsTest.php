<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\RpEvaluation;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvaluationFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TraineeProfile $trainee;

    private TrainingProgram $program;

    private TrainingHistory $history;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $this->trainee = TraineeProfile::factory()->create(['user_id' => $this->user->id]);
        $this->program = TrainingProgram::factory()->create(['required_evaluations' => ['learnings_insights', 'overall_evaluation']]);
        TrainingRegistration::factory()->create(['trainee_id' => $this->trainee->id, 'training_program_id' => $this->program->id]);
        $this->history = TrainingHistory::factory()->create(['trainee_id' => $this->trainee->id, 'training_program_id' => $this->program->id]);
    }

    private function overallAnswers(): array
    {
        return [
            'appreciated' => 'Hands-on activities',
            'relevance' => 'Very relevant',
            'ratings' => [
                'expectations' => 5, 'objectives' => 5, 'content' => 4, 'activities' => 5, 'methodologies' => 4,
                'aids' => 4, 'resource_persons' => 5, 'duration' => 3, 'management_team' => 5, 'facilities' => 4,
                'accommodation' => null, 'food' => 4, 'overall' => 5,
            ],
        ];
    }

    public function test_officer_saves_the_checklist_and_it_comes_back_in_order(): void
    {
        $officer = User::factory()->projectOfficer()->create();

        $this->actingAs($officer)->putJson("/api/v1/training-programs/{$this->program->id}", [
            'name' => $this->program->name,
            'chain_levels' => ['Production'],
            'start_date' => '2026-12-10',
            'required_evaluations' => ['overall_evaluation', 'participant_feedback'],
        ])->assertOk()->assertJsonPath('data.required_evaluations', ['participant_feedback', 'overall_evaluation']);

        $this->actingAs($officer)->putJson("/api/v1/training-programs/{$this->program->id}", [
            'name' => $this->program->name,
            'chain_levels' => ['Production'],
            'start_date' => '2026-12-10',
            'required_evaluations' => ['not_a_form'],
        ])->assertStatus(422);
    }

    public function test_trainee_sees_only_the_required_forms_and_submits_them_once(): void
    {
        $this->actingAs($this->user)->getJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms")
            ->assertOk()
            ->assertJsonPath('data.*.code', ['learnings_insights', 'overall_evaluation'])
            ->assertJsonPath('data.0.submitted', false);

        // Not on this training's checklist.
        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/participant_feedback", [
            'answers' => ['ratings' => []],
        ])->assertStatus(422);

        // Learnings and insights are both required.
        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/learnings_insights", [
            'answers' => ['learnings' => 'Proper pruning'],
        ])->assertStatus(422)->assertJsonValidationErrors('answers.insights');

        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/learnings_insights", [
            'answers' => ['learnings' => 'Proper pruning', 'insights' => 'I will prune my cacao this month', 'extra' => 'ignored'],
        ])->assertCreated()->assertJsonMissingPath('data.answers.extra');

        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/learnings_insights", [
            'answers' => ['learnings' => 'again', 'insights' => 'again'],
        ])->assertStatus(422);

        // Accommodation may be left N/A, but the other ratings are required.
        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/overall_evaluation", [
            'answers' => $this->overallAnswers(),
        ])->assertCreated();

        $this->actingAs($this->user)->getJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms")
            ->assertJsonPath('data.0.submitted', true)
            ->assertJsonPath('data.1.submitted', true);
    }

    public function test_another_trainee_cannot_fill_someone_elses_form(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        TraineeProfile::factory()->create(['user_id' => $other->id]);

        $this->actingAs($other)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/learnings_insights", [
            'answers' => ['learnings' => 'x', 'insights' => 'y'],
        ])->assertForbidden();
    }

    public function test_certificate_waits_for_every_form_on_the_checklist(): void
    {
        $service = app(CertificateService::class);

        // The RP evaluation alone is no longer enough — it isn't even on this checklist.
        RpEvaluation::factory()->create(['trainee_id' => $this->trainee->id, 'training_history_id' => $this->history->id]);
        $this->assertNull($service->ensureIssued($this->trainee, $this->program));

        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/learnings_insights", [
            'answers' => ['learnings' => 'a', 'insights' => 'b'],
        ])->assertCreated();
        $this->assertNull($service->ensureIssued($this->trainee, $this->program->fresh()));

        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/overall_evaluation", [
            'answers' => $this->overallAnswers(),
        ])->assertCreated();
        $this->assertInstanceOf(Certificate::class, $service->ensureIssued($this->trainee, $this->program->fresh()));
    }

    public function test_a_training_with_an_empty_checklist_needs_no_forms(): void
    {
        $this->program->update(['required_evaluations' => []]);

        $this->assertInstanceOf(Certificate::class, app(CertificateService::class)->ensureIssued($this->trainee, $this->program->fresh()));
    }

    public function test_officer_summary_shows_who_submitted_and_averages(): void
    {
        $officer = User::factory()->projectOfficer()->create();
        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$this->history->id}/forms/overall_evaluation", [
            'answers' => $this->overallAnswers(),
        ])->assertCreated();

        $response = $this->actingAs($officer)->getJson("/api/v1/training-programs/{$this->program->id}/evaluations")->assertOk();

        $response->assertJsonPath('participants.0.forms', ['learnings_insights' => false, 'overall_evaluation' => true]);
        $overall = collect($response->json('forms'))->firstWhere('code', 'overall_evaluation');
        $this->assertSame(1, $overall['submitted']);
        $this->assertEquals(3, collect($overall['ratings'])->firstWhere('label', 'Duration of the training')['average']);
        $this->assertNull(collect($overall['ratings'])->firstWhere('label', 'Accommodation facilities and services')['average']);
        $this->assertSame(['Hands-on activities'], collect($overall['texts'])->first()['answers']);
        $this->assertSame(1, collect($overall['choices'][0]['counts'])->firstWhere('option', 'Very relevant')['count']);

        $this->actingAs($this->user)->getJson("/api/v1/training-programs/{$this->program->id}/evaluations")->assertForbidden();
    }
}
