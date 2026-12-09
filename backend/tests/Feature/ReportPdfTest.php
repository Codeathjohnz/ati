<?php

namespace Tests\Feature;

use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportPdfTest extends TestCase
{
    use RefreshDatabase;

    private function asOfficer(): User
    {
        return User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
    }

    public function test_attendance_report_opens_as_a_print_ready_page(): void
    {
        $trainee = TraineeProfile::factory()->create();
        $program = TrainingProgram::factory()->create();
        TrainingHistory::factory()->create([
            'trainee_id' => $trainee->id,
            'training_program_id' => $program->id,
            'chain_levels' => $program->chain_levels,
        ]);

        $response = $this->actingAs($this->asOfficer())->get('/api/v1/reports/attendance/pdf');

        $response->assertOk();
        // A print-ready page (the browser's dialog prints / saves it as PDF).
        $this->assertStringContainsString('text/html', $response->headers->get('Content-Type'));
        $response->assertSee('Print / Save as PDF');
    }

    public function test_document_compliance_report_opens_as_a_print_ready_page(): void
    {
        TraineeProfile::factory()->create();

        $response = $this->actingAs($this->asOfficer())->get('/api/v1/reports/document-compliance/pdf');

        $response->assertOk();
        // A print-ready page (the browser's dialog prints / saves it as PDF).
        $this->assertStringContainsString('text/html', $response->headers->get('Content-Type'));
        $response->assertSee('Print / Save as PDF');
    }

    public function test_competency_gaps_report_opens_as_a_print_ready_page(): void
    {
        TraineeProfile::factory()->create();

        $response = $this->actingAs($this->asOfficer())->get('/api/v1/reports/competency-gaps/pdf');

        $response->assertOk();
        // A print-ready page (the browser's dialog prints / saves it as PDF).
        $this->assertStringContainsString('text/html', $response->headers->get('Content-Type'));
        $response->assertSee('Print / Save as PDF');
    }

    public function test_demographics_report_opens_as_a_print_ready_page(): void
    {
        TraineeProfile::factory()->create();

        $response = $this->actingAs($this->asOfficer())->get('/api/v1/reports/demographics/pdf');

        $response->assertOk();
        // A print-ready page (the browser's dialog prints / saves it as PDF).
        $this->assertStringContainsString('text/html', $response->headers->get('Content-Type'));
        $response->assertSee('Print / Save as PDF');
    }
}
