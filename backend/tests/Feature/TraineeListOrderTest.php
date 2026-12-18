<?php

namespace Tests\Feature;

use App\Models\TraineeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TraineeListOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainees_with_an_active_account_are_listed_first(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        $active = fn () => User::factory()->trainee()->create()->id;

        TraineeProfile::factory()->create(['last_name' => 'Abad', 'user_id' => null]);
        TraineeProfile::factory()->create(['last_name' => 'Bacus', 'user_id' => User::factory()->trainee()->create(['is_active' => false])->id]);
        TraineeProfile::factory()->create(['last_name' => 'Zamora', 'user_id' => $active()]);
        TraineeProfile::factory()->create(['last_name' => 'Yap', 'user_id' => $active()]);

        $names = fn (string $query = '') => collect($this->actingAs($officer, 'sanctum')
            ->getJson('/api/v1/trainees'.$query)->assertOk()->json('data'))->pluck('account_active', 'last_name')->all();

        $this->assertSame(['Yap' => true, 'Zamora' => true, 'Bacus' => false, 'Abad' => null], $names());
        $this->assertSame(['Yap' => true, 'Zamora' => true], $names('?status=has_account'));
        // The order holds across pages.
        $this->assertSame(['Bacus' => false, 'Abad' => null], $names('?per_page=2&page=2'));
    }
}
