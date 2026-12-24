<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\TraineeProfile;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/** The Project Officer marks a participant present by hand, for someone who cannot scan the QR. */
class OfficerRecordedAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function setUpTraining(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 18:00', 'Asia/Manila')->utc());
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $program = TrainingProgram::factory()->create(['start_date' => '2026-12-14', 'end_date' => '2026-12-15', 'hours_per_session' => 4, 'required_hours' => 16]);
        $trainee = TraineeProfile::factory()->create(['user_id' => null]); // no account, no phone
        TrainingRegistration::create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id, 'registered_at' => now(), 'status' => 'selected']);

        return [$officer, $program, $trainee];
    }

    private function mark(User $officer, TrainingProgram $program, array $data)
    {
        return $this->actingAs($officer, 'sanctum')->putJson("/api/v1/training-programs/{$program->id}/attendance", $data);
    }

    public function test_officer_marks_a_participant_without_an_account_present_per_session(): void
    {
        [$officer, $program, $trainee] = $this->setUpTraining();

        foreach (['2026-12-14', '2026-12-15'] as $d) {
            $this->mark($officer, $program, ['trainee_id' => $trainee->id, 'date' => $d, 'period' => 'am', 'time_in' => '08:00', 'time_out' => '12:00'])->assertOk();
            $this->mark($officer, $program, ['trainee_id' => $trainee->id, 'date' => $d, 'period' => 'pm', 'time_in' => '13:00', 'time_out' => '17:00'])->assertOk();
        }
        // Editing a hand-recorded session: left at 3:00 PM on the last day.
        $this->mark($officer, $program, ['trainee_id' => $trainee->id, 'date' => '2026-12-15', 'period' => 'pm', 'time_in' => '13:00', 'time_out' => '15:00'])->assertOk();

        $p = collect($this->actingAs($officer, 'sanctum')->getJson("/api/v1/training-programs/{$program->id}/monitoring")->assertOk()->json('participants'))->firstWhere('trainee.id', $trainee->id);
        $this->assertTrue($p['attendance']['tracked']);
        $this->assertEquals(14.25, $p['attendance']['hours_attended']); // 4+4+4+(2h + 15-min grace)
        $this->assertSame(0, $p['attendance']['absences']);
        $this->assertSame(['officer'], collect($p['attendance']['sessions'])->pluck('source')->unique()->values()->all());
        $this->assertSame(4, AttendanceLog::count());
    }

    public function test_rules_protect_qr_scans_and_reject_bad_input(): void
    {
        [$officer, $program, $trainee] = $this->setUpTraining();
        $base = ['trainee_id' => $trainee->id, 'date' => '2026-12-14', 'period' => 'am', 'time_in' => '08:00', 'time_out' => '12:00'];

        $this->mark($officer, $program, [...$base, 'time_in' => '13:00', 'time_out' => '15:00'])->assertStatus(422); // afternoon time in a morning session
        $this->mark($officer, $program, [...$base, 'time_out' => '07:00'])->assertStatus(422)->assertJsonValidationErrors('time_out');
        $this->mark($officer, $program, [...$base, 'date' => '2026-12-16'])->assertStatus(422); // a future day
        $this->mark($officer, $program, [...$base, 'date' => '2026-12-13'])->assertStatus(422); // before the training

        $outsider = TraineeProfile::factory()->create();
        $this->mark($officer, $program, [...$base, 'trainee_id' => $outsider->id])->assertStatus(422);
        $waiting = TraineeProfile::factory()->create();
        TrainingRegistration::create(['trainee_id' => $waiting->id, 'training_program_id' => $program->id, 'registered_at' => now(), 'status' => 'waitlisted']);
        $this->mark($officer, $program, [...$base, 'trainee_id' => $waiting->id])->assertStatus(422);

        // A session scanned with the QR is not overwritten by hand.
        $scanner = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $profile = TraineeProfile::factory()->create(['user_id' => $scanner->id]);
        TrainingRegistration::create(['trainee_id' => $profile->id, 'training_program_id' => $program->id, 'registered_at' => now(), 'status' => 'selected']);
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00', 'Asia/Manila')->utc());
        $token = Crypt::encryptString(json_encode(['training_program_id' => $program->id, 'expires_at' => now()->addDay()->timestamp]));
        $this->actingAs($scanner)->postJson('/api/v1/trainee/me/attend', ['token' => $token])->assertSuccessful();
        Carbon::setTestNow(Carbon::parse('2026-12-15 18:00', 'Asia/Manila')->utc());
        $this->mark($officer, $program, [...$base, 'trainee_id' => $profile->id, 'date' => '2026-12-15'])->assertStatus(422);
        $qrLog = AttendanceLog::where('trainee_id', $profile->id)->first();
        $this->actingAs($officer, 'sanctum')->deleteJson("/api/v1/training-programs/{$program->id}/attendance/{$qrLog->id}")->assertStatus(422);

        // A hand-recorded session can be removed; trainees cannot record attendance this way.
        $id = $this->mark($officer, $program, $base)->assertOk()->json('log_id');
        $this->actingAs($scanner, 'sanctum')->putJson("/api/v1/training-programs/{$program->id}/attendance", $base)->assertForbidden();
        $this->actingAs($officer, 'sanctum')->deleteJson("/api/v1/training-programs/{$program->id}/attendance/{$id}")->assertOk();
        $this->assertNull(AttendanceLog::find($id));
    }
}
