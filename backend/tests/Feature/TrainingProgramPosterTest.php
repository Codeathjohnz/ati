<?php

namespace Tests\Feature;

use App\Models\TrainingProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrainingProgramPosterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function officer(): User
    {
        return User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
    }

    public function test_an_officer_can_upload_a_poster_and_it_is_resized_to_a_jpeg(): void
    {
        $program = TrainingProgram::factory()->create();

        $response = $this->actingAs($this->officer())->post(
            "/api/v1/training-programs/{$program->id}/poster",
            ['poster' => UploadedFile::fake()->image('poster.png', 2400, 3000)],
            ['Accept' => 'application/json']
        );

        $response->assertOk();
        $this->assertStringContainsString("/api/v1/training-programs/{$program->id}/poster?v=", $response->json('poster_url'));

        $path = $program->fresh()->poster_path;
        Storage::disk('local')->assertExists($path);
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertSame(1600, max($w, $h));
    }

    public function test_the_poster_is_public_and_appears_on_the_program(): void
    {
        $program = TrainingProgram::factory()->create();
        $this->actingAs($this->officer())->post("/api/v1/training-programs/{$program->id}/poster",
            ['poster' => UploadedFile::fake()->image('p.jpg', 800, 1000)], ['Accept' => 'application/json'])->assertOk();

        auth()->forgetGuards();
        $this->get("/api/v1/training-programs/{$program->id}/poster")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_replacing_a_poster_deletes_the_old_file_and_removing_clears_it(): void
    {
        $officer = $this->officer();
        $program = TrainingProgram::factory()->create();

        $this->actingAs($officer)->post("/api/v1/training-programs/{$program->id}/poster",
            ['poster' => UploadedFile::fake()->image('a.jpg', 600, 800)], ['Accept' => 'application/json']);
        $first = $program->fresh()->poster_path;

        $this->actingAs($officer)->post("/api/v1/training-programs/{$program->id}/poster",
            ['poster' => UploadedFile::fake()->image('b.jpg', 600, 800)], ['Accept' => 'application/json']);
        Storage::disk('local')->assertMissing($first);

        $this->actingAs($officer)->deleteJson("/api/v1/training-programs/{$program->id}/poster")->assertOk();
        $this->assertNull($program->fresh()->poster_path);
        $this->get("/api/v1/training-programs/{$program->id}/poster")->assertNotFound();
    }

    public function test_non_images_are_rejected(): void
    {
        $program = TrainingProgram::factory()->create();

        $this->actingAs($this->officer())->post("/api/v1/training-programs/{$program->id}/poster",
            ['poster' => UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }

    public function test_trainees_cannot_upload_posters(): void
    {
        $trainee = User::factory()->create(['role' => User::ROLE_TRAINEE]);
        $program = TrainingProgram::factory()->create();

        $this->actingAs($trainee)->post("/api/v1/training-programs/{$program->id}/poster",
            ['poster' => UploadedFile::fake()->image('p.jpg')], ['Accept' => 'application/json'])->assertForbidden();
    }
}
