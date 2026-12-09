<?php

namespace Tests\Feature;

use App\Models\DocumentSubmission;
use App\Models\RequiredDocument;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DigitalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private TraineeProfile $trainee;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['re_entry_plan', 'pre_test', 'post_test', 'evaluation_form', 'attendance_sheet', 'information_sheet'] as $i => $code) {
            RequiredDocument::factory()->create(['code' => $code, 'name' => $code, 'is_active' => true, 'sort_order' => $i]);
        }
        $this->user = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $this->trainee = TraineeProfile::factory()->create([
            'user_id' => $this->user->id,
            'sex' => 'Female', 'birthdate' => '1990-01-01', 'contact_number' => '09170000000',
            'city_municipality' => 'Butuan City', 'province' => 'Agusan del Norte', 'educational_level' => 'College',
        ]);
    }

    /** Checks in by QR, as the attendance scan does. */
    private function attend(TrainingProgram $program): TrainingHistory
    {
        return app(AttendanceService::class)->record($this->trainee, $program, now()->toDateString(), 'Recorded via QR code attendance.', $this->user->id);
    }

    private function docState(TrainingHistory $history, string $code): array
    {
        $s = DocumentSubmission::where('training_history_id', $history->id)
            ->whereHas('requiredDocument', fn ($q) => $q->where('code', $code))->first();

        return [(bool) $s?->submitted, $s?->review_status];
    }

    private function submitOverall(TrainingHistory $history): void
    {
        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$history->id}/forms/overall_evaluation", ['answers' => [
            'appreciated' => 'Hands-on activities',
            'relevance' => 'Very relevant',
            'ratings' => [
                'expectations' => 5, 'objectives' => 5, 'content' => 4, 'activities' => 5, 'methodologies' => 4,
                'aids' => 4, 'resource_persons' => 5, 'duration' => 3, 'management_team' => 5, 'facilities' => 4,
                'accommodation' => null, 'food' => 4, 'overall' => 5,
            ],
        ]])->assertCreated();
    }

    public function test_qr_attendance_and_online_evaluation_complete_their_documents_in_every_training(): void
    {
        $program = TrainingProgram::factory()->create(['required_evaluations' => ['overall_evaluation']]);
        $history = $this->attend($program);

        $this->assertSame([true, 'approved'], $this->docState($history, 'attendance_sheet'));
        $this->assertSame([false, 'pending'], $this->docState($history, 'evaluation_form'));

        $this->submitOverall($history);
        $this->assertSame([true, 'approved'], $this->docState($history, 'evaluation_form'));

        // Not digital-only: the rest still go through uploads / officer review.
        $this->assertSame([false, 'pending'], $this->docState($history, 'information_sheet'));
    }

    public function test_a_digital_only_training_completes_documents_online_and_refuses_uploads(): void
    {
        Storage::fake('trainee_documents');
        $program = TrainingProgram::factory()->create(['required_evaluations' => ['overall_evaluation'], 'digital_documents' => true]);
        $history = $this->attend($program);

        $this->assertSame([true, 'approved'], $this->docState($history, 'information_sheet'));
        $this->assertSame([true, 'approved'], $this->docState($history, 'pre_test')); // no online pre-test published

        $doc = RequiredDocument::where('code', 'evaluation_form')->first();
        $this->actingAs($this->user)->postJson(
            "/api/v1/trainee/me/training-history/{$history->id}/documents/{$doc->id}/upload",
            ['file' => UploadedFile::fake()->create('eval.pdf', 100, 'application/pdf')]
        )->assertStatus(422);

        // The Re-Entry Plan is filled in online and waits for the officer.
        $answers = ['goals' => 'Apply IPM', 'action_steps' => 'Set up traps', 'timeline' => 'January', 'resources_needed' => 'Traps', 'expected_results' => 'Less pests'];
        $this->actingAs($this->user)->postJson("/api/v1/trainee/me/training-history/{$history->id}/re-entry-plan", ['answers' => $answers])
            ->assertCreated()->assertJsonPath('data.review_status', 'pending');
        $this->assertSame([true, 'pending'], $this->docState($history, 're_entry_plan'));

        $this->actingAs($this->user)->getJson('/api/v1/trainee/me/documents')
            ->assertOk()->assertJsonPath('per_training.0.digital_documents', true);
    }

    public function test_the_trainee_can_view_their_record_but_not_someone_elses(): void
    {
        $program = TrainingProgram::factory()->create(['required_evaluations' => ['overall_evaluation']]);
        $history = $this->attend($program);
        $this->submitOverall($history);

        $this->actingAs($this->user)->getJson("/api/v1/trainee/me/training-history/{$history->id}/record")
            ->assertOk()
            ->assertJsonPath('data.attendance.via_qr', true)
            ->assertJsonPath('data.evaluation_forms.0.submitted', true)
            ->assertJsonPath('data.profile_missing', []);

        $other = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        TraineeProfile::factory()->create(['user_id' => $other->id]);
        $this->actingAs($other)->getJson("/api/v1/trainee/me/training-history/{$history->id}/record")->assertForbidden();
    }
}
