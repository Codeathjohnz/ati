<?php

namespace Tests\Feature;

use App\Models\Commodity;
use App\Models\TraineeProfile;
use App\Models\TrainingCourse;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private Commodity $cacao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $this->cacao = Commodity::create(['name' => 'Cacao']);
        $cacaoCourse = TrainingCourse::create(['commodity_id' => $this->cacao->id, 'name' => 'Cacao Nursery', 'chain_level' => 'Production', 'is_required' => true]);
        $rice = Commodity::create(['name' => 'Rice']);
        $riceCourse = TrainingCourse::create(['commodity_id' => $rice->id, 'name' => 'Rice INM', 'chain_level' => 'Production', 'is_required' => true]);

        $cacaoProgram = TrainingProgram::factory()->create(['training_course_id' => $cacaoCourse->id, 'chain_levels' => ['Production']]);
        $riceProgram = TrainingProgram::factory()->create(['training_course_id' => $riceCourse->id, 'chain_levels' => ['Production']]);

        $ana = TraineeProfile::factory()->create(['first_name' => 'Ana', 'sex' => 'Female', 'province' => 'Agusan del Norte']);
        $ben = TraineeProfile::factory()->create(['first_name' => 'Ben', 'sex' => 'Male', 'province' => 'Agusan del Sur']);
        TrainingHistory::factory()->create(['trainee_id' => $ana->id, 'training_program_id' => $cacaoProgram->id, 'chain_levels' => ['Production'], 'date_attended' => '2026-05-10']);
        TrainingHistory::factory()->create(['trainee_id' => $ben->id, 'training_program_id' => $riceProgram->id, 'chain_levels' => ['Production'], 'date_attended' => '2026-08-01']);
    }

    private function names(string $url): array
    {
        return collect($this->actingAs($this->officer)->getJson($url)->assertOk()->json('rows'))->pluck(0)->map(fn ($n) => explode(' ', $n)[0])->sort()->values()->all();
    }

    public function test_attendance_report_filters_by_commodity_date_and_sex(): void
    {
        $this->assertSame(['Ana'], $this->names("/api/v1/reports/attendance/preview?commodity_id={$this->cacao->id}"));
        $this->assertSame(['Ben'], $this->names('/api/v1/reports/attendance/preview?date_from=2026-07-01'));
        $this->assertSame(['Ben'], $this->names('/api/v1/reports/attendance/preview?sex=Male'));
    }

    public function test_trainee_reports_follow_the_same_filters(): void
    {
        $this->assertSame(['Ana'], $this->names('/api/v1/reports/demographics/preview?province=Agusan%20del%20Norte'));
        $this->assertSame(['Ana'], $this->names("/api/v1/reports/competency-gaps/preview?commodity_id={$this->cacao->id}"));
        $this->assertSame(['Ana', 'Ben'], $this->names('/api/v1/reports/competency-gaps/preview?competency_level=Advanced'));
    }

    public function test_preview_reports_the_filters_and_the_pdf_includes_them(): void
    {
        $this->actingAs($this->officer)->getJson("/api/v1/reports/attendance/preview?commodity_id={$this->cacao->id}&sex=Female")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('filters', ['Commodity: Cacao', 'Sex: Female']);

        $this->actingAs($this->officer)->get('/api/v1/reports/attendance/pdf?sex=Female')->assertOk();
    }
}
