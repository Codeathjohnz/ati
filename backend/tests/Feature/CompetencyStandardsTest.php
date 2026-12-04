<?php

namespace Tests\Feature;

use App\Models\Commodity;
use App\Models\TraineeProfile;
use App\Models\TrainingCourse;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\CompetencyGapAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompetencyStandardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CompetencyGapAnalysisService::forgetStandards();
    }

    private function course(Commodity $commodity, string $name, string $level, bool $required = true): TrainingCourse
    {
        return TrainingCourse::create(['commodity_id' => $commodity->id, 'name' => $name, 'chain_level' => $level, 'is_required' => $required]);
    }

    private function attend(TraineeProfile $trainee, TrainingCourse $course): void
    {
        $program = TrainingProgram::factory()->create(['training_course_id' => $course->id, 'chain_levels' => [$course->chain_level]]);
        TrainingHistory::factory()->create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id, 'chain_levels' => [$course->chain_level]]);
        CompetencyGapAnalysisService::forgetStandards();
    }

    private function summary(TraineeProfile $trainee): array
    {
        return app(CompetencyGapAnalysisService::class)->summarize($trainee->fresh());
    }

    public function test_a_production_only_commodity_does_not_require_the_other_four_levels(): void
    {
        $chicken = Commodity::create(['name' => 'Chicken & Eggs']);
        $layer = $this->course($chicken, 'Layer Chicken Production and Management', 'Production');
        $trainee = TraineeProfile::factory()->create();

        $this->attend($trainee, $layer);
        $s = $this->summary($trainee);

        $this->assertSame('standard', $s['basis']);
        $this->assertSame([], $s['gaps']);
        $this->assertSame('Advanced', $s['commodities'][0]['competency_level']);
        $statuses = collect($s['chain_levels'])->pluck('status', 'chain_level');
        $this->assertSame('Complete', $statuses['Production']);
        foreach (['Post-Harvest', 'Processing', 'Marketing', 'Consumption'] as $level) {
            $this->assertSame('Not Required', $statuses[$level], $level);
        }
    }

    public function test_a_missing_required_course_within_one_level_is_a_gap(): void
    {
        $chicken = Commodity::create(['name' => 'Chicken & Eggs']);
        $layer = $this->course($chicken, 'Layer Chicken Production', 'Production');
        $this->course($chicken, 'Free-Range Chicken Production', 'Production');
        $trainee = TraineeProfile::factory()->create();

        $this->attend($trainee, $layer);
        $c = $this->summary($trainee)['commodities'][0];

        $this->assertSame(50.0, (float) $c['percent']);
        $this->assertSame('Developmental', $c['competency_level']);
        $this->assertSame(['Free-Range Chicken Production'], array_column($c['missing_courses'], 'name'));
        $this->assertSame('Partially Complete (Gap)', collect($c['chain_levels'])->firstWhere('chain_level', 'Production')['status']);
    }

    public function test_optional_courses_never_create_gaps(): void
    {
        $chicken = Commodity::create(['name' => 'Chicken & Eggs']);
        $layer = $this->course($chicken, 'Layer Chicken Production', 'Production');
        $this->course($chicken, 'Egg Grading Seminar', 'Post-Harvest', required: false);
        $trainee = TraineeProfile::factory()->create();

        $this->attend($trainee, $layer);
        $s = $this->summary($trainee);

        $this->assertSame([], $s['gaps']);
        $this->assertSame('Not Required', collect($s['chain_levels'])->firstWhere('chain_level', 'Post-Harvest')['status']);
    }

    public function test_a_multi_level_commodity_shows_the_missing_level_as_a_gap(): void
    {
        $cacao = Commodity::create(['name' => 'Cacao']);
        $nursery = $this->course($cacao, 'Cacao Nursery Establishment', 'Production');
        $this->course($cacao, 'Cacao Fermentation and Processing', 'Processing');
        $trainee = TraineeProfile::factory()->create();

        $this->attend($trainee, $nursery);
        $s = $this->summary($trainee);

        $this->assertSame(['Processing'], $s['gaps']);
        $this->assertSame('Developmental', $s['commodities'][0]['competency_level']);
    }

    public function test_gaps_are_kept_per_commodity(): void
    {
        $chicken = Commodity::create(['name' => 'Chicken & Eggs']);
        $rice = Commodity::create(['name' => 'Rice']);
        $layer = $this->course($chicken, 'Layer Chicken Production', 'Production');
        $this->course($rice, 'Rice IPDM', 'Production');
        $trainee = TraineeProfile::factory()->create();

        $this->attend($trainee, $layer);
        $s = $this->summary($trainee);

        // A rice course is not a gap for someone who has only trained in chicken & eggs.
        $this->assertSame(['Chicken & Eggs'], array_column($s['commodities'], 'name'));
        $this->assertSame([], $s['gaps']);
    }

    public function test_without_any_standard_it_falls_back_to_all_five_levels(): void
    {
        $trainee = TraineeProfile::factory()->create();
        $program = TrainingProgram::factory()->create(['chain_levels' => ['Production']]);
        TrainingHistory::factory()->create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id, 'chain_levels' => ['Production']]);

        $s = $this->summary($trainee);

        $this->assertSame('default', $s['basis']);
        $this->assertSame(['Post-Harvest', 'Processing', 'Marketing', 'Consumption'], $s['gaps']);
    }

    public function test_a_program_takes_its_courses_single_chain_level_and_cannot_have_several(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $cacao = Commodity::create(['name' => 'Cacao']);
        $processing = $this->course($cacao, 'Cacao Fermentation and Processing', 'Processing');

        $this->actingAs($officer)->postJson('/api/v1/training-programs', [
            'name' => 'Cacao Fermentation — Batch 4', 'start_date' => '2027-02-01', 'training_course_id' => $processing->id,
        ])->assertCreated()->assertJsonPath('data.chain_levels', ['Processing']);

        $this->actingAs($officer)->postJson('/api/v1/training-programs', [
            'name' => 'Mixed', 'start_date' => '2027-02-01', 'chain_levels' => ['Production', 'Processing'],
        ])->assertUnprocessable()->assertJsonValidationErrors('chain_levels');
    }

    public function test_unused_commodities_and_courses_can_be_deleted_but_ones_with_trainings_cannot(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $test = Commodity::create(['name' => 'kokoberry']);
        $unused = $this->course($test, 'abc', 'Production');
        $real = Commodity::create(['name' => 'Cacao']);
        $used = $this->course($real, 'Cacao Nursery', 'Production');
        TrainingProgram::factory()->create(['training_course_id' => $used->id]);

        $this->actingAs($officer)->deleteJson("/api/v1/competency-standards/courses/{$used->id}")->assertStatus(422);
        $this->actingAs($officer)->deleteJson("/api/v1/competency-standards/commodities/{$real->id}")->assertStatus(422);

        $this->actingAs($officer)->deleteJson("/api/v1/competency-standards/commodities/{$test->id}")->assertOk();
        $this->assertDatabaseMissing('commodities', ['id' => $test->id]);
        $this->assertDatabaseMissing('training_courses', ['id' => $unused->id]);
        $this->assertDatabaseHas('training_courses', ['id' => $used->id]);
    }

    public function test_standards_are_public_and_only_staff_can_change_them(): void
    {
        $chicken = Commodity::create(['name' => 'Chicken & Eggs']);
        $layer = $this->course($chicken, 'Layer Chicken Production', 'Production');

        $this->getJson('/api/v1/competency-standards')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Chicken & Eggs')
            ->assertJsonPath('data.0.required_chain_levels', ['Production']);

        $trainee = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $this->actingAs($trainee)->putJson("/api/v1/competency-standards/courses/{$layer->id}", [
            'commodity_id' => $chicken->id, 'name' => $layer->name, 'chain_level' => 'Production', 'is_required' => false,
        ])->assertForbidden();

        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $this->actingAs($officer)->putJson("/api/v1/competency-standards/courses/{$layer->id}", [
            'commodity_id' => $chicken->id, 'name' => $layer->name, 'chain_level' => 'Production', 'is_required' => false,
        ])->assertOk();
        $this->assertFalse($layer->fresh()->is_required);
    }
}
