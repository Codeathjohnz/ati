<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResourcePersonAccountsListTest extends TestCase
{
    use RefreshDatabase;

    public function test_officers_get_the_active_resource_person_accounts_for_the_dropdown(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);
        User::factory()->create(['role' => User::ROLE_RESOURCE_PERSON, 'name' => 'Maricel Tucong']);
        User::factory()->create(['role' => User::ROLE_RESOURCE_PERSON, 'name' => 'Ernie Malazarte']);
        User::factory()->create(['role' => User::ROLE_RESOURCE_PERSON, 'name' => 'Deactivated Person', 'is_active' => false]);
        User::factory()->trainee()->create(['name' => 'Some Trainee']);

        $this->actingAs($officer, 'sanctum')->getJson('/api/v1/resource-person-accounts')
            ->assertOk()->assertExactJson(['data' => ['Ernie Malazarte', 'Maricel Tucong']]);

        $trainee = User::factory()->trainee()->create();
        $this->actingAs($trainee, 'sanctum')->getJson('/api/v1/resource-person-accounts')->assertForbidden();
    }
}
