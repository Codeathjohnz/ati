<?php

namespace Tests\Feature;

use App\Models\TraineeProfile;
use App\Models\TrainingConfirmation;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use App\Notifications\TrainingAnnounced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpcomingTrainingsTest extends TestCase
{
    use RefreshDatabase;

    private function trainee(): array
    {
        $user = User::factory()->create(['role' => User::ROLE_TRAINEE]);

        return [$user, TraineeProfile::factory()->create(['user_id' => $user->id])];
    }

    private function upcoming(array $attrs = []): TrainingProgram
    {
        return TrainingProgram::factory()->create([
            'status' => 'upcoming',
            'start_date' => now()->addWeek()->toDateString(),
            'end_date' => now()->addWeek()->addDays(2)->toDateString(),
            ...$attrs,
        ]);
    }

    public function test_trainees_see_upcoming_and_ongoing_trainings_from_every_officer(): void
    {
        [$user] = $this->trainee();
        $erl = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER, 'name' => 'Erl']);
        $juan = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER, 'name' => 'Juan']);

        $this->upcoming(['name' => 'Erl Upcoming', 'created_by' => $erl->id]);
        $this->upcoming(['name' => 'Juan Ongoing', 'created_by' => $juan->id, 'status' => 'ongoing',
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString()]);
        TrainingProgram::factory()->create(['name' => 'Old One', 'status' => 'completed']);
        $this->upcoming(['name' => 'Cancelled', 'status' => 'cancelled']);

        $response = $this->actingAs($user)->getJson('/api/v1/trainee/me/upcoming-trainings')->assertOk();

        $this->assertEqualsCanonicalizing(['Erl Upcoming', 'Juan Ongoing'], collect($response->json('data'))->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Erl', 'Juan'], collect($response->json('data'))->pluck('organizer')->all());
    }

    public function test_a_qr_registration_shows_as_already_registered(): void
    {
        [$user, $trainee] = $this->trainee();
        $program = $this->upcoming();
        TrainingRegistration::create(['trainee_id' => $trainee->id, 'training_program_id' => $program->id, 'registered_at' => now()]);

        $this->actingAs($user)->getJson('/api/v1/trainee/me/upcoming-trainings')
            ->assertOk()
            ->assertJsonPath('data.0.is_registered', true);
    }

    public function test_joining_puts_the_trainee_on_the_master_list_and_confirms_them(): void
    {
        [$user, $trainee] = $this->trainee();
        $program = $this->upcoming(['is_posted' => false]);

        $this->actingAs($user)->postJson("/api/v1/trainee/me/training-programs/{$program->id}/register")->assertCreated();

        $this->assertDatabaseHas('training_registrations', ['trainee_id' => $trainee->id, 'training_program_id' => $program->id]);
        $this->assertDatabaseHas('training_confirmations', [
            'trainee_id' => $trainee->id, 'training_program_id' => $program->id, 'status' => TrainingConfirmation::STATUS_CONFIRMED,
        ]);

        $this->actingAs($user)->deleteJson("/api/v1/trainee/me/training-programs/{$program->id}/register")->assertOk();
        $this->assertDatabaseCount('training_registrations', 0);
        $this->assertDatabaseHas('training_confirmations', ['trainee_id' => $trainee->id, 'status' => TrainingConfirmation::STATUS_DECLINED]);
    }

    public function test_a_completed_training_cannot_be_joined(): void
    {
        [$user] = $this->trainee();
        $program = TrainingProgram::factory()->create(['status' => 'completed', 'is_posted' => false]);

        $this->actingAs($user)->postJson("/api/v1/trainee/me/training-programs/{$program->id}/register")->assertStatus(422);
    }

    public function test_confirming_from_the_confirmation_list_also_joins_the_master_list(): void
    {
        [$user, $trainee] = $this->trainee();
        $program = $this->upcoming();
        $confirmation = TrainingConfirmation::create([
            'trainee_id' => $trainee->id, 'training_program_id' => $program->id, 'status' => TrainingConfirmation::STATUS_PENDING,
        ]);

        $this->actingAs($user)->postJson("/api/v1/trainee/me/confirmations/{$confirmation->id}/respond", ['status' => 'confirmed'])->assertOk();

        $this->assertDatabaseHas('training_registrations', ['trainee_id' => $trainee->id, 'training_program_id' => $program->id]);
    }

    public function test_creating_an_upcoming_training_notifies_every_active_trainee(): void
    {
        [$user] = $this->trainee();
        [$other] = $this->trainee();
        $inactive = User::factory()->create(['role' => User::ROLE_TRAINEE, 'is_active' => false]);
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);

        $this->upcoming(['name' => 'Mushroom Batch 3', 'created_by' => $officer->id]);

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $officer->notifications()->count());

        $this->actingAs($user)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.data.name', 'Mushroom Batch 3')
            ->assertJsonPath('data.0.data.kind', TrainingAnnounced::KIND_NEW);

        $this->actingAs($user)->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->actingAs($user)->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_completed_and_historical_trainings_do_not_notify(): void
    {
        [$user] = $this->trainee();

        TrainingProgram::factory()->create(['status' => 'completed']);
        $this->upcoming(['is_historical' => true]);

        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_a_schedule_change_notifies_only_registered_trainees(): void
    {
        $program = $this->upcoming();
        [$registered, $profile] = $this->trainee();
        [$bystander] = $this->trainee();
        TrainingRegistration::create(['trainee_id' => $profile->id, 'training_program_id' => $program->id, 'registered_at' => now()]);

        $program->update(['venue' => 'ATI-RTC XIII, Taguibo, Butuan City']);

        $this->assertSame(1, $registered->notifications()->count());
        $this->assertSame(TrainingAnnounced::KIND_CHANGED, $registered->notifications()->first()->data['kind']);
        $this->assertSame(0, $bystander->notifications()->count());
    }
}
