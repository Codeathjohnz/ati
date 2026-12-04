<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RpRankingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RpRankingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RpRankingService::forget();
    }

    private function evals(string $code, string $name, int $count, int $score, ?string $disliked = null, string $training = 'ATI-13-X-1'): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'rp_code' => $code, 'resource_person_name' => $name, 'training_code' => $training,
                'training_title' => 'Sample Training', 'delivery_date' => '2026-05-01',
                'clarity_objectives' => $score, 'topic_organization' => $score, 'clarity_presentation' => $score,
                'instructional_aids_quality' => $score, 'teaching_ability' => $score, 'question_answering_ability' => $score,
                'participant_interest' => $score, 'time_management' => $score, 'topic_ending' => $score, 'overall_satisfaction' => $score,
                'liked_about_rp' => $score >= 4 ? 'Very knowledgeable' : null, 'disliked_about_rp' => $disliked,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('historical_rp_evaluations')->insert($rows);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_rps_are_ranked_by_ratings_and_comments(): void
    {
        $this->evals('#RP-AAAAA', 'Ana Reyes', 40, 5, 'wala');
        $this->evals('#RP-BBBBB', 'Ben Cruz', 40, 4, 'Too fast, boring');

        $rows = $this->actingAs($this->admin())->getJson('/api/v1/admin/rp-rankings')->assertOk()->json('data');

        $this->assertSame(['Ana Reyes', 'Ben Cruz'], array_column($rows, 'name'));
        $this->assertSame([1, 2], array_column($rows, 'rank'));
        $this->assertGreaterThan($rows[1]['comment_score'], $rows[0]['comment_score']);
    }

    public function test_a_few_perfect_scores_do_not_outrank_many_near_perfect_ones(): void
    {
        $this->evals('#RP-FEW01', 'Few Perfect', 3, 5);
        $this->evals('#RP-MANY1', 'Many Great', 200, 5);
        $this->evals('#RP-MANY2', 'Filler', 200, 4);

        $rows = $this->actingAs($this->admin())->getJson('/api/v1/admin/rp-rankings?min_responses=1')->json('data');
        $names = array_column($rows, 'name');

        $this->assertLessThan(array_search('Few Perfect', $names), array_search('Many Great', $names));
    }

    public function test_rps_with_too_few_responses_are_listed_but_not_ranked(): void
    {
        $this->evals('#RP-AAAAA', 'Ana Reyes', 12, 5);
        $this->evals('#RP-SMALL', 'Small Sample', 4, 5);

        $rows = collect($this->actingAs($this->admin())->getJson('/api/v1/admin/rp-rankings?min_responses=10')->json('data'))->keyBy('name');

        $this->assertSame(1, $rows['Ana Reyes']['rank']);
        $this->assertNull($rows['Small Sample']['rank']);
    }

    public function test_name_spellings_and_excel_autofilled_codes_merge_into_one_rp(): void
    {
        $this->evals('#RP-ZY9TP', 'Melanio M. Catayas Jr.', 5, 5);
        $this->evals('#RP-XQ1AB', 'Mr. Melanio M. Catayas, Jr.', 5, 5, null, 'ATI-13-X-2');
        foreach (['#RP-3A6PG', '#RP-3A7PG', '#RP-3A8PG', '#RP-3A9PG'] as $code) {
            $this->evals($code, 'Jo Ann M. Gonzales', 2, 5, null, 'ATI-13-X-3');
        }

        $rows = collect($this->actingAs($this->admin())->getJson('/api/v1/admin/rp-rankings?min_responses=1')->json('data'));

        $this->assertCount(2, $rows);
        $this->assertSame(10, $rows->firstWhere('name', 'Melanio M. Catayas Jr.')['responses']);
        $this->assertSame(['#RP-3A6PG'], $rows->firstWhere('name', 'Jo Ann M. Gonzales')['codes']);
    }

    public function test_the_detail_view_has_criteria_and_labelled_comments(): void
    {
        $this->evals('#RP-BBBBB', 'Ben Cruz', 15, 4, 'Paspas kaayo mo storya');

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/rp-rankings/RP-BBBBB')->assertOk();

        $this->assertEquals(4.0, $response->json('criteria.teaching_ability'));
        $this->assertSame('Paspas kaayo mo storya', $response->json('sample_comments.negative.0.text'));
        $this->assertSame('Very knowledgeable', $response->json('sample_comments.positive.0.text'));
    }

    public function test_only_admins_can_see_rankings(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);

        $this->actingAs($officer)->getJson('/api/v1/admin/rp-rankings')->assertForbidden();
    }
}
