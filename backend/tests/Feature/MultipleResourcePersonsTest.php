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

class MultipleResourcePersonsTest extends TestCase
{
    use RefreshDatabase;

    private function likert(array $extra = []): array
    {
        return [
            'clarity_objectives' => 5, 'topic_organization' => 5, 'clarity_presentation' => 4, 'instructional_aids_quality' => 4,
            'teaching_ability' => 5, 'question_answering_ability' => 5, 'participant_interest' => 4, 'time_management' => 4,
            'topic_ending' => 5, 'overall_satisfaction' => 5, ...$extra,
        ];
    }

    private function trainee(TrainingProgram $program): array
    {
        $user = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $trainee = TraineeProfile::factory()->create(['user_id' => $user->id]);
        TrainingRegistration::factory()->create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id]);
        $history = TrainingHistory::factory()->create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id]);

        return [$user, $trainee, $history];
    }

    private function threeRpProgram(): TrainingProgram
    {
        return TrainingProgram::factory()->create([
            'resource_persons' => ['Ana Cruz', 'Ben Reyes', 'Carla Lim'],
            'resource_person_name' => 'Ana Cruz; Ben Reyes; Carla Lim',
            'topics' => [
                ['name' => 'Soil health', 'duration' => '2 hrs', 'resource_person' => 'Ana Cruz'],
                ['name' => 'Grafting', 'duration' => '3 hrs', 'resource_person' => 'Ben Reyes'],
                ['name' => 'Pruning', 'duration' => '1 hr', 'resource_person' => 'Ben Reyes'],
                ['name' => 'Marketing', 'duration' => '1 hr', 'resource_person' => 'Carla Lim'],
            ],
            'required_evaluations' => ['rp_evaluation'],
        ]);
    }

    public function test_officer_saves_several_rps_each_with_topics(): void
    {
        $officer = User::factory()->projectOfficer()->create();

        $response = $this->actingAs($officer)->postJson('/api/v1/training-programs', [
            'name' => 'Cacao Training',
            'chain_levels' => ['Production'],
            'start_date' => '2026-12-10',
            'resource_persons' => ['Ana Cruz', ' Ben Reyes ', 'ana cruz'],
            'topics' => [
                ['name' => 'Soil health', 'duration' => '2 hrs', 'resource_person' => 'ana cruz'],
                ['name' => 'Grafting', 'duration' => '', 'resource_person' => 'Ben Reyes'],
                ['name' => 'Unknown', 'resource_person' => 'Nobody'],
            ],
        ])->assertCreated();

        $response->assertJsonPath('data.resource_persons', ['Ana Cruz', 'Ben Reyes'])
            ->assertJsonPath('data.resource_person_name', 'Ana Cruz; Ben Reyes')
            ->assertJsonPath('data.topics.0.resource_person', 'Ana Cruz')
            ->assertJsonPath('data.topics.1.duration', null)
            ->assertJsonPath('data.topics.2.resource_person', null);
    }

    public function test_a_training_with_three_rps_needs_three_evaluations(): void
    {
        $program = $this->threeRpProgram();
        [$user, $trainee, $history] = $this->trainee($program);
        $url = "/api/v1/trainee/me/training-history/{$history->id}/evaluation";

        // Each RP comes with only the topics they delivered.
        $this->actingAs($user)->getJson($url)->assertOk()
            ->assertJsonPath('resource_persons.1.name', 'Ben Reyes')
            ->assertJsonPath('resource_persons.1.topics.*.name', ['Grafting', 'Pruning'])
            ->assertJsonPath('resource_persons.1.submitted', false);

        // Which RP must be said when there are several.
        $this->actingAs($user)->postJson($url, $this->likert())->assertStatus(422);

        $this->actingAs($user)->postJson($url, $this->likert(['resource_person' => 'Ben Reyes']))->assertCreated();
        $this->actingAs($user)->postJson($url, $this->likert(['resource_person' => 'ben reyes']))->assertStatus(422); // once per RP

        $this->actingAs($user)->getJson("/api/v1/trainee/me/training-history/{$history->id}/forms")
            ->assertJsonPath('data.0.submitted', false)
            ->assertJsonPath('data.0.progress', ['done' => 1, 'total' => 3]);

        $service = app(CertificateService::class);
        $this->assertNull($service->ensureIssued($trainee, $program));

        $this->actingAs($user)->postJson($url, $this->likert(['resource_person' => 'Ana Cruz']))->assertCreated();
        $this->actingAs($user)->postJson($url, $this->likert(['resource_person' => 'Carla Lim', 'overall_satisfaction' => 3]))->assertCreated();

        $this->assertSame(3, RpEvaluation::where('training_history_id', $history->id)->count());
        $this->assertInstanceOf(Certificate::class, $service->ensureIssued($trainee, $program->fresh()));

        // The officer sees each RP's results separately.
        $officer = User::factory()->projectOfficer()->create();
        $rp = collect($this->actingAs($officer)->getJson("/api/v1/training-programs/{$program->id}/evaluations")->json('forms'))->firstWhere('code', 'rp_evaluation');
        $this->assertSame(1, $rp['submitted']);
        $carla = collect($rp['by_resource_person'])->firstWhere('name', 'Carla Lim');
        $this->assertSame(1, $carla['submitted']);
        $this->assertEquals(3, collect($carla['ratings'])->firstWhere('label', 'Overall level of satisfaction')['average']);
    }

    public function test_an_evaluation_from_before_multiple_rps_still_counts(): void
    {
        $program = $this->threeRpProgram();
        [$user, , $history] = $this->trainee($program);
        RpEvaluation::factory()->create(['trainee_id' => $history->trainee_id, 'training_history_id' => $history->id, 'resource_person' => null]);

        $this->actingAs($user)->getJson("/api/v1/trainee/me/training-history/{$history->id}/forms")
            ->assertJsonPath('data.0.submitted', true)
            ->assertJsonPath('data.0.progress', ['done' => 3, 'total' => 3]);
    }

    public function test_a_single_rp_training_needs_no_choice(): void
    {
        $program = TrainingProgram::factory()->create(['resource_persons' => ['Ana Cruz'], 'resource_person_name' => 'Ana Cruz']);
        [$user, , $history] = $this->trainee($program);

        $this->actingAs($user)->postJson("/api/v1/trainee/me/training-history/{$history->id}/evaluation", $this->likert())->assertCreated()
            ->assertJsonPath('data.resource_person', 'Ana Cruz');
    }
}
