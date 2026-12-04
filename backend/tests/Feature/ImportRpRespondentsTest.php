<?php

namespace Tests\Feature;

use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Services\DocumentComplianceService;
use App\Support\FilipinoNameSex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportRpRespondentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_named_respondents_become_trainees_with_attendance(): void
    {
        $program = TrainingProgram::factory()->create(['description' => 'Training code: T-001', 'chain_levels' => ['Production']]);

        $rows = [
            ['respondent_num' => 1, 'respondent_name' => 'MARIA DELA CRUZ', 'training_code' => 'T-001', 'delivery_date' => '2024-03-01'],
            ['respondent_num' => 2, 'respondent_name' => 'Maria dela Cruz', 'training_code' => 'T-001', 'delivery_date' => '2024-03-02'], // same person
            ['respondent_num' => 3, 'respondent_name' => 'Juan Santos Jr.', 'training_code' => 'T-001', 'delivery_date' => '2024-03-01'],
            ['respondent_num' => 4, 'respondent_name' => 'Pedro', 'training_code' => 'T-001', 'delivery_date' => '2024-03-01'], // one word: skipped
            ['respondent_num' => 5, 'respondent_name' => 'Someone Else', 'training_code' => 'NOPE', 'delivery_date' => '2024-03-01'], // unknown training
        ];
        DB::table('historical_rp_evaluations')->insert($rows);

        $this->artisan('import:rp-respondents')->assertSuccessful();

        $this->assertSame(2, TraineeProfile::where('source', 'rp_evaluation_dataset')->count());
        $maria = TraineeProfile::where('first_name', 'Maria')->firstOrFail();
        $this->assertSame('dela cruz', strtolower($maria->last_name));
        $this->assertSame('Female', $maria->sex);
        $this->assertNull($maria->email);
        $this->assertNull($maria->province);

        $juan = TraineeProfile::where('first_name', 'Juan')->firstOrFail();
        $this->assertSame('Santos', $juan->last_name);
        $this->assertSame('Male', $juan->sex);

        $history = TrainingHistory::where('trainee_id', $maria->id)->sole();
        $this->assertSame('2024-03-01', $history->date_attended->toDateString());
        $this->assertSame('rp_evaluation_dataset', $history->source);

        // Imported attendance predates document tracking.
        $this->assertSame('Not Tracked', app(DocumentComplianceService::class)->evaluateForTrainee($maria)['overall_status']);

        // Re-running adds nothing.
        $this->artisan('import:rp-respondents')->assertSuccessful();
        $this->assertSame(2, TraineeProfile::count());
        $this->assertSame(2, TrainingHistory::count());
    }

    public function test_sex_is_guessed_only_when_the_name_is_clear(): void
    {
        $this->assertSame('Female', FilipinoNameSex::guess('Rosalinda'));
        $this->assertSame('Male', FilipinoNameSex::guess('Reynaldo'));
        $this->assertNull(FilipinoNameSex::guess('Jun-Jun Q'));
        $this->assertNull(FilipinoNameSex::guess(''));
    }
}
