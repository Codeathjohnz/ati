<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\JoinController;
use App\Models\Barangay;
use App\Models\Location;
use App\Models\TraineeProfile;
use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class RegistrationQrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $butuan = Location::create(['region' => 'Caraga', 'province' => 'Agusan del Norte', 'city_municipality' => 'Butuan City']);
        Barangay::create(['location_id' => $butuan->id, 'name' => 'Libertad', 'psgc_code' => '1600202001']);
        $bayugan = Location::create(['region' => 'Caraga', 'province' => 'Agusan del Sur', 'city_municipality' => 'Bayugan City']);
        Barangay::create(['location_id' => $bayugan->id, 'name' => 'Poblacion', 'psgc_code' => '1600301001']);
    }

    private function joinToken(TrainingProgram $program, int $expiresInSeconds = 3600): string
    {
        return Crypt::encryptString(json_encode([
            'purpose' => JoinController::PURPOSE,
            'training_program_id' => $program->id,
            'expires_at' => now()->addSeconds($expiresInSeconds)->timestamp,
        ]));
    }

    private function signupPayload(string $token, array $overrides = []): array
    {
        return [
            'token' => $token,
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'sex' => 'Female',
            'province' => 'Agusan del Norte',
            'city_municipality' => 'Butuan City',
            'barangay' => 'Libertad',
            'email' => 'maria.santos@example.com',
            'username' => 'maria.santos',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            ...$overrides,
        ];
    }

    public function test_an_officer_can_generate_a_registration_qr_code(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $program = TrainingProgram::factory()->create();

        $response = $this->actingAs($officer)->getJson("/api/v1/training-programs/{$program->id}/registration-qr");

        $response->assertOk()->assertJsonStructure(['qr_data_uri', 'join_url', 'expires_at']);
        $this->assertStringContainsString('/join?token=', $response->json('join_url'));
    }

    public function test_a_trainee_cannot_generate_a_registration_qr_code(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $program = TrainingProgram::factory()->create();

        $this->actingAs($user)->getJson("/api/v1/training-programs/{$program->id}/registration-qr")->assertForbidden();
    }

    public function test_the_public_join_page_shows_the_program(): void
    {
        $program = TrainingProgram::factory()->create(['name' => 'Cacao Nursery Training']);

        $this->getJson('/api/v1/join?token='.urlencode($this->joinToken($program)))
            ->assertOk()
            ->assertJsonPath('training_program.name', 'Cacao Nursery Training');
    }

    public function test_scanning_creates_an_account_profile_and_registration(): void
    {
        $program = TrainingProgram::factory()->create();

        $response = $this->postJson('/api/v1/join/register', $this->signupPayload($this->joinToken($program)));

        $response->assertCreated()->assertJsonStructure(['token', 'user', 'training_program']);
        $user = User::where('username', 'maria.santos')->firstOrFail();
        $this->assertSame(User::ROLE_TRAINEE, $user->role);
        $trainee = TraineeProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertDatabaseHas('training_registrations', [
            'trainee_id' => $trainee->id,
            'training_program_id' => $program->id,
        ]);
    }

    public function test_a_taken_username_is_rejected(): void
    {
        User::factory()->create(['username' => 'maria.santos']);
        $program = TrainingProgram::factory()->create();

        $this->postJson('/api/v1/join/register', $this->signupPayload($this->joinToken($program)))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_an_expired_link_cannot_create_an_account(): void
    {
        $program = TrainingProgram::factory()->create();

        $this->postJson('/api/v1/join/register', $this->signupPayload($this->joinToken($program, -60)))
            ->assertStatus(422);
        $this->assertDatabaseMissing('users', ['username' => 'maria.santos']);
    }

    public function test_an_attendance_token_cannot_be_used_to_sign_up(): void
    {
        $program = TrainingProgram::factory()->create();
        $attendanceToken = Crypt::encryptString(json_encode([
            'training_program_id' => $program->id,
            'expires_at' => now()->addHour()->timestamp,
        ]));

        $this->postJson('/api/v1/join/register', $this->signupPayload($attendanceToken))->assertStatus(422);
    }

    public function test_a_registration_token_cannot_be_used_to_record_attendance(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        TraineeProfile::factory()->create(['user_id' => $user->id]);
        $program = TrainingProgram::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/trainee/me/attend', ['token' => $this->joinToken($program)])
            ->assertStatus(422);
        $this->assertDatabaseCount('training_history', 0);
    }

    public function test_an_existing_trainee_can_join_through_the_link(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $trainee = TraineeProfile::factory()->create(['user_id' => $user->id]);
        $program = TrainingProgram::factory()->create();
        $token = $this->joinToken($program);

        $this->actingAs($user)->postJson('/api/v1/trainee/me/join', ['token' => $token])
            ->assertOk()->assertJsonPath('already_registered', false);
        $this->actingAs($user)->postJson('/api/v1/trainee/me/join', ['token' => $token])
            ->assertOk()->assertJsonPath('already_registered', true);

        $this->assertDatabaseCount('training_registrations', 1);
        $this->assertDatabaseHas('training_registrations', ['trainee_id' => $trainee->id, 'training_program_id' => $program->id]);
    }

    public function test_email_is_required_for_password_recovery(): void
    {
        $program = TrainingProgram::factory()->create();

        $this->postJson('/api/v1/join/register', $this->signupPayload($this->joinToken($program), ['email' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_the_barangay_must_belong_to_the_chosen_city(): void
    {
        $program = TrainingProgram::factory()->create();

        // "Poblacion" exists, but in Bayugan — not Butuan.
        $this->postJson('/api/v1/join/register', $this->signupPayload($this->joinToken($program), ['barangay' => 'Poblacion']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barangay');
    }

    public function test_the_barangay_list_is_public_and_per_city(): void
    {
        $butuan = Location::where('city_municipality', 'Butuan City')->first();

        $this->getJson("/api/v1/join/barangays?location_id={$butuan->id}")
            ->assertOk()
            ->assertExactJson(['Libertad']);
    }
}
