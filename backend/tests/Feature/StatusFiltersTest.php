<?php

namespace Tests\Feature;

use App\Models\Commodity;
use App\Models\DocumentSubmission;
use App\Models\RequiredDocument;
use App\Models\TraineeProfile;
use App\Models\TrainingCourse;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function officer(): User
    {
        return User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
    }

    public function test_training_programs_filter_by_status_and_return_tab_counts(): void
    {
        TrainingProgram::factory()->count(2)->create(['status' => 'upcoming']);
        TrainingProgram::factory()->create(['status' => 'ongoing']);
        TrainingProgram::factory()->count(3)->create(['status' => 'completed']);

        $response = $this->actingAs($this->officer())->getJson('/api/v1/training-programs?status=upcoming')->assertOk();

        $this->assertSame(2, $response->json('meta.total'));
        $this->assertSame(2, $response->json('status_counts.upcoming'));
        $this->assertSame(1, $response->json('status_counts.ongoing'));
        $this->assertSame(3, $response->json('status_counts.completed'));
        $this->assertSame(6, $response->json('status_counts.all'));
    }

    public function test_training_programs_filter_by_participants_and_commodity(): void
    {
        $cacao = Commodity::create(['name' => 'Cacao']);
        $course = TrainingCourse::create(['commodity_id' => $cacao->id, 'name' => 'Cacao Nursery', 'chain_level' => 'Production', 'is_required' => true]);
        $withPeople = TrainingProgram::factory()->create(['training_course_id' => $course->id]);
        TrainingProgram::factory()->create();
        TrainingRegistration::create(['trainee_id' => TraineeProfile::factory()->create()->id, 'training_program_id' => $withPeople->id, 'registered_at' => now()]);

        $officer = $this->officer();
        $this->actingAs($officer)->getJson('/api/v1/training-programs?has_participants=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $withPeople->id);
        $this->actingAs($officer)->getJson("/api/v1/training-programs?commodity_id={$cacao->id}")
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $withPeople->id);
    }

    public function test_trainees_filter_by_status(): void
    {
        $doc = RequiredDocument::create(['code' => 're_entry_plan', 'name' => 'Re-Entry Plan', 'is_active' => true]);
        $program = TrainingProgram::factory()->create();

        $complete = TraineeProfile::factory()->create(['first_name' => 'Complete']);
        $missing = TraineeProfile::factory()->create(['first_name' => 'Missing']);
        $fresh = TraineeProfile::factory()->create(['first_name' => 'Fresh']);

        foreach ([[$complete, true, 'approved'], [$missing, false, 'pending']] as [$trainee, $submitted, $status]) {
            $history = TrainingHistory::factory()->create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id]);
            DocumentSubmission::create([
                'trainee_id' => $trainee->id, 'training_history_id' => $history->id, 'required_document_id' => $doc->id,
                'submitted' => $submitted, 'review_status' => $status,
            ]);
        }

        $officer = $this->officer();
        $names = fn (string $status) => collect($this->actingAs($officer)->getJson("/api/v1/trainees?status={$status}")->assertOk()->json('data'))->pluck('first_name')->all();

        $this->assertSame(['Complete'], $names('docs_complete'));
        $this->assertSame(['Missing'], $names('docs_missing'));
        $this->assertSame(['Fresh'], $names('no_trainings'));
    }
}
