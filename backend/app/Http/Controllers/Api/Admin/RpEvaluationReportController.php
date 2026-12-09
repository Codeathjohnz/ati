<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\RpEvaluationReportService;
use App\Support\SimpleXlsxWriter;
use Illuminate\Http\Request;

/**
 * Admin: the RP evaluation reports in ATI's own export layout — "Full
 * Evaluation" (one row per respondent per Resource Person) and "Per Topic
 * Evaluation" (one row per respondent per topic) — as an Excel file or a
 * print-ready page. Optional filters: date_from, date_to, training (title
 * or TMIS code), resource_person.
 */
class RpEvaluationReportController extends Controller
{
    private const REPORTS = [
        'full' => ['RP Full Evaluation Report', 'Full Evaluation', 'RP_Full_Evaluation_Report'],
        'topic' => ['RP Topic Evaluation Report', 'Per Topic Evaluation', 'RP_Topic_Evaluation_Report'],
    ];

    /** A browser can lay out and print a few thousand rows; the full set (20k+) belongs in the Excel file. */
    private const PRINT_LIMIT = 2000;

    public function download(Request $request, string $type, RpEvaluationReportService $reports)
    {
        [, $sheet, $file] = self::REPORTS[$type];
        @set_time_limit(300);

        $xlsx = new SimpleXlsxWriter($sheet);
        $xlsx->addRow($this->headers($type), true);
        foreach ($reports->rows($type, $request) as $row) {
            $xlsx->addRow($row);
        }

        return response()->download($xlsx->save(), $file.'_'.now()->year.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function print(Request $request, string $type, RpEvaluationReportService $reports)
    {
        [$title] = self::REPORTS[$type];
        @set_time_limit(300);
        $logoPath = public_path('images/certificate/logos.png');

        $rows = [];
        $total = 0;
        foreach ($reports->rows($type, $request) as $row) {
            if (++$total <= self::PRINT_LIMIT) {
                $rows[] = $row;
            }
        }

        return response()->view('reports.generic-table', [
            'title' => $title,
            'headers' => $this->headers($type),
            'rows' => $rows,
            'note' => $total > self::PRINT_LIMIT
                ? 'Showing the first '.number_format(self::PRINT_LIMIT).' of '.number_format($total).' records. Narrow the filters (dates, training or resource person) to print a specific set, or use Download Excel for every record.'
                : null,
            'filters' => $this->filterSummary($request),
            'logo' => is_file($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null,
        ])->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function headers(string $type): array
    {
        return $type === 'topic' ? RpEvaluationReportService::TOPIC_HEADERS : RpEvaluationReportService::FULL_HEADERS;
    }

    private function filterSummary(Request $request): array
    {
        return array_values(array_filter([
            $request->filled('date_from') ? 'From '.$request->string('date_from') : null,
            $request->filled('date_to') ? 'To '.$request->string('date_to') : null,
            $request->filled('training') ? 'Training: '.$request->string('training') : null,
            $request->filled('resource_person') ? 'Resource Person: '.$request->string('resource_person') : null,
        ]));
    }
}
