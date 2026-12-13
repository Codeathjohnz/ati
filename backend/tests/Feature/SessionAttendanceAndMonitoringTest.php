<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/** Panel feedback: per-session attendance, training monitoring, participant limits, compliance tracker, RP accounts. */
class SessionAttendanceAndMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $manilaTime): void
    {
        Carbon::setTestNow(Carbon::parse($manilaTime, 'Asia/Manila')->utc());
    }

    private function trainee(): array
    {
        $user = User::factory()->create(['role' => User::ROLE_TRAINEE]);

        return [$user, TraineeProfile::factory()->create(['user_id' => $user->id])];
    }

    private function token(TrainingProgram $program): string
    {
        return Crypt::encryptString(json_encode(['training_program_id' => $program->id, 'expires_at' => now()->addDays(3)->timestamp]));
    }

    private function scan(User $user, TrainingProgram $program)
    {
        return $this->actingAs($user)->postJson('/api/v1/trainee/me/attend', ['token' => $this->token($program)]);
    }

    public function test_scans_record_morning_and_afternoon_time_in_and_out_with_hours(): void
    {
        [$user] = $this->trainee();
        $program = TrainingProgram::factory()->create(['start_date' => '2026-12-14', 'end_date' => '2026-12-15', 'hours_per_session' => 4]);

        $this->at('2026-12-14 08:00');
        $this->scan($user, $program)->assertSuccessful()->assertJsonPath('session.action', 'time_in')->assertJsonPath('session.period', 'am');
        $this->at('2026-12-14 08:02');
        $this->scan($user, $program)->assertJsonPath('session.action', 'repeat');
        $this->at('2026-12-14 12:10'); // lunch scan closes the morning
        $this->scan($user, $program)->assertJsonPath('session.action', 'time_out')->assertJsonPath('session.period', 'am');
        $this->at('2026-12-14 13:00');
        $this->scan($user, $program)->assertJsonPath('session.action', 'time_in')->assertJsonPath('session.period', 'pm');
        $this->at('2026-12-14 15:00');
        $this->scan($user, $program)->assertJsonPath('session.action', 'time_out');

        $this->assertSame(1, TrainingHistory::count());
        $this->assertSame(2, AttendanceLog::count());

        // Next day after the training: day 2 was missed entirely.
        $this->at('2026-12-16 09:00');
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $res = $this->actingAs($officer)->getJson("/api/v1/training-programs/{$program->id}/monitoring")->assertOk();
        $p = $res->json('participants.0');
        $this->assertEquals(6.25, $p['attendance']['hours_attended']); // 4 (capped) + 2 h and the 15-minute grace
        $this->assertEquals(16, $p['attendance']['hours_required']);
        $this->assertSame(2, $p['attendance']['absences']);
        $this->assertFalse($p['attendance']['complete']);
        $this->assertSame('Incomplete', $p['status']);
        $this->assertStringContainsString('Attendance: 6.25 of 16', $p['missing'][0]);
    }

    public function test_officer_can_close_a_session_for_everyone_still_timed_in(): void
    {
        [$user] = $this->trainee();
        $program = TrainingProgram::factory()->create(['start_date' => '2026-12-14', 'end_date' => '2026-12-14']);
        $this->at('2026-12-14 08:30');
        $this->scan($user, $program);

        $this->at('2026-12-14 18:00');
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $this->actingAs($officer)->postJson("/api/v1/training-programs/{$program->id}/sessions/close", ['date' => '2026-12-14', 'period' => 'am'])
            ->assertOk()->assertJsonPath('count', 1);

        $log = AttendanceLog::first();
        $this->assertSame('officer', $log->time_out_source);
        $this->assertSame('12:00', $log->time_out->setTimezone('Asia/Manila')->format('H:i'));
    }

    public function test_participant_limit_sends_late_joiners_to_the_waiting_list_and_blocks_their_check_in(): void
    {
        $program = TrainingProgram::factory()->create(['max_participants' => 1, 'is_posted' => true, 'status' => 'upcoming']);
        [$first] = $this->trainee();
        [$second] = $this->trainee();

        $this->actingAs($first)->postJson("/api/v1/trainee/me/training-programs/{$program->id}/register")->assertSuccessful()->assertJsonPath('data.status', 'selected');
        $this->actingAs($second)->postJson("/api/v1/trainee/me/training-programs/{$program->id}/register")->assertSuccessful()->assertJsonPath('data.status', 'waitlisted');

        $this->scan($second, $program)->assertStatus(422)->assertJsonFragment(['message' => 'You are on the waiting list for this training. Please wait for the Project Officer to select you.']);

        // Officer frees the seat and selects the waitlisted person.
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $firstReg = TrainingRegistration::where('trainee_id', $first->traineeProfile->id)->first();
        $secondReg = TrainingRegistration::where('trainee_id', $second->traineeProfile->id)->first();
        $this->actingAs($officer)->patchJson("/api/v1/training-programs/{$program->id}/participants/{$secondReg->id}", ['status' => 'selected'])->assertStatus(422);
        $this->actingAs($officer)->deleteJson("/api/v1/training-programs/{$program->id}/participants/{$firstReg->id}")->assertOk();
        $this->actingAs($officer)->patchJson("/api/v1/training-programs/{$program->id}/participants/{$secondReg->id}", ['status' => 'selected'])->assertOk();
        $this->scan($second, $program)->assertSuccessful();
    }

    public function test_officer_can_add_a_trainee_to_a_training(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $program = TrainingProgram::factory()->create();
        $trainee = TraineeProfile::factory()->create();

        $this->actingAs($officer)->postJson("/api/v1/training-programs/{$program->id}/participants", ['trainee_id' => $trainee->id])->assertCreated();
        $this->actingAs($officer)->postJson("/api/v1/training-programs/{$program->id}/participants", ['trainee_id' => $trainee->id])
            ->assertStatus(422)->assertJsonFragment(['message' => "{$trainee->full_name} is already a participant of this training."]);

        $this->actingAs($officer)->getJson("/api/v1/training-programs/{$program->id}/monitoring")
            ->assertOk()->assertJsonPath('not_yet_attended.0.trainee.id', $trainee->id)->assertJsonPath('not_yet_attended.0.added_by_officer', true);
    }

    public function test_compliance_tracker_computes_each_records_compliance(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        TrainingHistory::factory()->count(2)->create();

        $res = $this->actingAs($officer)->getJson('/api/v1/compliance-tracker')->assertOk();
        $this->assertSame(2, $res->json('summary.records'));
        $this->assertSame($res->json('summary.passed') + $res->json('summary.incomplete'), 2);
        $this->assertArrayHasKey('percent', $res->json('data.0'));

        $trainee = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $this->actingAs($trainee)->getJson('/api/v1/compliance-tracker')->assertForbidden();
    }

    public function test_resource_person_sees_only_their_own_trainings(): void
    {
        $rp = User::factory()->create(['role' => User::ROLE_RESOURCE_PERSON, 'name' => 'Maria Santos']);
        $mine = TrainingProgram::factory()->create(['resource_persons' => ['Maria Santos', 'Pedro Cruz']]);
        $other = TrainingProgram::factory()->create(['resource_persons' => ['Pedro Cruz']]);

        $res = $this->actingAs($rp)->getJson('/api/v1/resource-person/me')->assertOk();
        $this->assertSame([$mine->id], collect($res->json('trainings'))->pluck('id')->all());

        $mine->update([
            'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(4)->toDateString(), 'status' => 'upcoming',
            'topics' => [['name' => 'Soil Health', 'duration' => '2 hrs', 'resource_person' => 'Maria Santos'], ['name' => 'Marketing', 'duration' => '1 hr', 'resource_person' => 'Pedro Cruz']],
        ]);
        $this->actingAs($rp)->getJson('/api/v1/resource-person/me')->assertJsonPath('trainings.0.status', 'upcoming')->assertJsonPath('trainings.0.topics.0.name', 'Soil Health');
        $this->actingAs($rp)->getJson("/api/v1/resource-person/trainings/{$mine->id}")->assertOk()
            ->assertJsonPath('status', 'upcoming')
            ->assertJsonCount(4, 'sessions') // 2 days × morning / afternoon
            ->assertJsonPath('topics.0.mine', true)
            ->assertJsonPath('topics.1.mine', false)
            ->assertJsonPath('topics.1.resource_person', 'Pedro Cruz');
        $this->actingAs($rp)->getJson("/api/v1/resource-person/trainings/{$other->id}")->assertForbidden();
        $this->actingAs($rp)->getJson('/api/v1/trainees')->assertForbidden();
    }

    public function test_admin_can_create_a_resource_person_and_gets_clear_errors(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        User::factory()->create(['username' => 'taken', 'email' => 'taken@example.com']);

        $this->actingAs($admin)->postJson('/api/v1/admin/users', [
            'name' => 'Maria Santos', 'username' => 'maria', 'email' => 'maria@example.com', 'password' => 'Maria@1234', 'role' => 'resource_person',
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/api/v1/admin/users', [
            'name' => 'X', 'username' => 'taken', 'email' => 'taken@example.com', 'password' => '123', 'role' => 'project_officer',
        ])->assertStatus(422)
            ->assertJsonPath('errors.username.0', 'The username "taken" is already used by another account. Choose a different one.')
            ->assertJsonPath('errors.email.0', 'The email "taken@example.com" is already used by another account. Each account needs its own email.')
            ->assertJsonPath('errors.password.0', 'The password must be at least 8 characters long.');
    }
}
