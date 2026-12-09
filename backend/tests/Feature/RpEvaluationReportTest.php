<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RpEvaluationReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class RpEvaluationReportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    private function seedHistorical(): void
    {
        $base = ['rp_code' => '#RP-TEST1', 'training_code' => 'ATI-13-TEST', 'resource_person_name' => 'Maria Santos',
            'training_title' => 'Training on Organic Vegetable Production', 'delivery_date' => '2026-03-10',
            'created_at' => now(), 'updated_at' => now()];

        DB::table('historical_rp_evaluations')->insert([...$base, 'respondent_num' => 1, 'respondent_name' => 'Juan Dela Cruz',
            'clarity_objectives' => 5, 'topic_organization' => 4, 'clarity_presentation' => 5, 'instructional_aids_quality' => 4,
            'teaching_ability' => 5, 'question_answering_ability' => 5, 'participant_interest' => 4, 'time_management' => 5,
            'topic_ending' => 5, 'overall_satisfaction' => 5, 'liked_about_rp' => 'Clear examples']);
        DB::table('historical_rp_topic_evaluations')->insert([...$base, 'respondent_num' => 1, 'respondent_name' => 'Juan Dela Cruz',
            'topic' => 'Module 1: Soil Preparation', 'relevance' => 3, 'time_allocation' => 2, 'methodology' => 2]);
    }

    /** Reads the first sheet's XML out of a downloaded xlsx. */
    private function sheetXml(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $content);
        $zip = new ZipArchive();
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbook = $zip->getFromName('xl/workbook.xml');
        $zip->close();
        unlink($path);

        return $workbook.$xml;
    }

    public function test_full_report_downloads_in_the_dataset_layout(): void
    {
        $this->seedHistorical();

        $response = $this->actingAs($this->admin())->get('/api/v1/admin/rp-evaluation-reports/full/download');

        $response->assertOk();
        $this->assertStringContainsString('RP_Full_Evaluation_Report_', $response->headers->get('Content-Disposition'));
        $xml = $this->sheetXml(file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString('Full Evaluation', $xml);
        foreach (RpEvaluationReportService::FULL_HEADERS as $header) {
            $this->assertStringContainsString(htmlspecialchars($header, ENT_XML1), $xml);
        }
        $this->assertStringContainsString('Maria Santos', $xml);
        $this->assertStringContainsString('Clear examples', $xml);
    }

    public function test_topic_report_downloads_in_the_dataset_layout(): void
    {
        $this->seedHistorical();

        $response = $this->actingAs($this->admin())->get('/api/v1/admin/rp-evaluation-reports/topic/download');

        $response->assertOk();
        $xml = $this->sheetXml(file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString('Per Topic Evaluation', $xml);
        $this->assertStringContainsString('Module 1: Soil Preparation', $xml);
    }

    public function test_print_page_applies_filters(): void
    {
        $this->seedHistorical();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/api/v1/admin/rp-evaluation-reports/full/print?resource_person=Maria')
            ->assertOk()->assertSee('Print / Save as PDF')->assertSee('Juan Dela Cruz')->assertSee('Resource Person: Maria');

        $this->actingAs($admin)->get('/api/v1/admin/rp-evaluation-reports/full/print?resource_person=Nobody')
            ->assertOk()->assertDontSee('Juan Dela Cruz')->assertSee('No records found.');
    }

    public function test_only_admins_can_export(): void
    {
        $officer = User::factory()->create(['role' => User::ROLE_PROJECT_OFFICER]);

        $this->actingAs($officer)->get('/api/v1/admin/rp-evaluation-reports/full/download')->assertForbidden();
        $this->actingAs($this->admin())->get('/api/v1/admin/rp-evaluation-reports/other/download')->assertNotFound();
    }
}
