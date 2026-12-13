<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commodity;
use App\Models\TraineeProfile;
use App\Models\TrainingHistory;
use App\Models\TrainingProgram;
use App\Services\CompetencyGapAnalysisService;
use App\Services\DocumentComplianceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Data Export & Reports. All four reports share one set of filters (query
 * string), so the on-screen preview, the printable PDF and the CSV always
 * contain exactly the same rows:
 *
 *  date_from / date_to       attendance date
 *  training_program_id       a specific training
 *  commodity_id              trainings of one commodity
 *  chain_level               attendance at a level / a gap at a level
 *  province, city_municipality, sex, educational_level   trainee profile
 *  compliance_status         Passed | Incomplete | Not Tracked | No Records   (document compliance)
 *  competency_level          Foundational | Developmental | Advanced   (competency gap)
 */
class ReportController extends Controller
{
    private const REPORTS = [
        'attendance' => ['Training Attendance Report', 'attendance-report'],
        'document-compliance' => ['Document Compliance Report', 'document-compliance-report'],
        'competency-gaps' => ['Competency Gap Report', 'competency-gap-report'],
        'demographics' => ['Trainee Demographics Report', 'trainee-demographics-report'],
    ];

    public function __construct(
        private DocumentComplianceService $documents,
        private CompetencyGapAnalysisService $gaps,
    ) {
    }

    public function attendance(Request $request): StreamedResponse { return $this->csvFor('attendance', $request); }

    public function attendancePdf(Request $request) { return $this->pdfFor('attendance', $request); }

    public function documentCompliance(Request $request): StreamedResponse { return $this->csvFor('document-compliance', $request); }

    public function documentCompliancePdf(Request $request) { return $this->pdfFor('document-compliance', $request); }

    public function competencyGaps(Request $request): StreamedResponse { return $this->csvFor('competency-gaps', $request); }

    public function competencyGapsPdf(Request $request) { return $this->pdfFor('competency-gaps', $request); }

    public function demographics(Request $request): StreamedResponse { return $this->csvFor('demographics', $request); }

    public function demographicsPdf(Request $request) { return $this->pdfFor('demographics', $request); }

    /** On-screen preview: the first rows plus the total, under the same filters. */
    public function preview(Request $request, string $report)
    {
        abort_unless(isset(self::REPORTS[$report]), 404);
        [$header, $rows] = $this->build($report, $request);

        return response()->json([
            'title' => self::REPORTS[$report][0],
            'filters' => $this->filterSummary($request),
            'header' => $header,
            'rows' => array_slice($rows, 0, 8),
            'total' => count($rows),
        ]);
    }

    public function traineeActivityHistoryPdf(TraineeProfile $trainee)
    {
        $trainee->load(['trainingHistory.trainingProgram']);

        $pdf = Pdf::loadView('reports.activity-history', [
            'trainee' => $trainee,
            'documentCompliance' => $this->documents->evaluateForTrainee($trainee),
            'competencyGaps' => $this->gaps->summarize($trainee),
        ]);

        return $pdf->download('activity-history-'.$trainee->id.'.pdf');
    }

    // ---------------------------------------------------------------------

    private function csvFor(string $report, Request $request): StreamedResponse
    {
        [$header, $rows] = $this->build($report, $request);

        return $this->csv(self::REPORTS[$report][1].'.csv', $header, $rows);
    }

    private function pdfFor(string $report, Request $request)
    {
        [$header, $rows] = $this->build($report, $request);

        return $this->pdf(self::REPORTS[$report][0], $header, $rows, self::REPORTS[$report][1].'.pdf', $this->filterSummary($request));
    }

    /** @return array{0: array, 1: array} */
    private function build(string $report, Request $request): array
    {
        return match ($report) {
            'attendance' => $this->attendanceData($request),
            'document-compliance' => $this->documentComplianceData($request),
            'competency-gaps' => $this->competencyGapsData($request),
            'demographics' => $this->demographicsData($request),
        };
    }

    /** Trainee-profile filters (sex, location, education). */
    private function applyTraineeFilters(Builder|Relation $query, Request $request): Builder|Relation
    {
        foreach (['sex', 'province', 'city_municipality', 'educational_level'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->string($field)->toString());
            }
        }

        return $query;
    }

    /** Training filters on an attendance (training_history) query. */
    private function applyTrainingFilters(Builder|Relation $query, Request $request, bool $withChainLevel = true): Builder|Relation
    {
        if ($request->filled('date_from')) {
            $query->whereDate('date_attended', '>=', $request->date('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date_attended', '<=', $request->date('date_to'));
        }
        if ($request->filled('training_program_id')) {
            $query->where('training_program_id', $request->integer('training_program_id'));
        }
        if ($request->filled('commodity_id')) {
            $query->whereHas('trainingProgram.trainingCourse', fn ($q) => $q->where('commodity_id', $request->integer('commodity_id')));
        }
        if ($withChainLevel && $request->filled('chain_level')) {
            $query->whereJsonContains('chain_levels', $request->string('chain_level')->toString());
        }

        return $query;
    }

    private function hasTrainingFilter(Request $request): bool
    {
        return $request->hasAny(['date_from', 'date_to', 'training_program_id', 'commodity_id'])
            && collect(['date_from', 'date_to', 'training_program_id', 'commodity_id'])->contains(fn ($f) => $request->filled($f));
    }

    /** Trainees (with their matching attendances) for the trainee-level reports. */
    private function trainees(Request $request)
    {
        $query = $this->applyTraineeFilters(TraineeProfile::query(), $request)->orderBy('last_name')->orderBy('first_name');

        if ($this->hasTrainingFilter($request)) {
            $query->whereHas('trainingHistory', fn ($q) => $this->applyTrainingFilters($q, $request, false));
        }

        return $query->with(['trainingHistory' => fn ($q) => $this->applyTrainingFilters($q, $request, false)->with('trainingProgram')])->get();
    }

    private function attendanceData(Request $request): array
    {
        $query = TrainingHistory::with(['trainee', 'trainingProgram.trainingCourse.commodity', 'attendanceLogs'])
            ->whereHas('trainee', fn ($q) => $this->applyTraineeFilters($q, $request));
        $rows = $this->applyTrainingFilters($query, $request)->orderByDesc('date_attended')->get();
        $progress = app(\App\Services\TrainingProgressService::class);

        return [
            ['Trainee', 'Sex', 'Province', 'City/Municipality', 'Training Program', 'Commodity', 'Chain Level', 'Date Attended', 'Sessions Attended', 'Hours (attended / required)', 'Absences'],
            $rows->map(function (TrainingHistory $h) use ($progress) {
                // Morning / afternoon session attendance; imported and single check-in records have no session log.
                $a = $h->trainingProgram ? $progress->attendance($h, $h->trainingProgram) : null;
                $tracked = $a && $a['tracked'];

                return [
                    $h->trainee?->full_name,
                    $h->trainee?->sex,
                    $h->trainee?->province,
                    $h->trainee?->city_municipality,
                    $h->trainingProgram?->name,
                    $h->trainingProgram?->trainingCourse?->commodity?->name ?? '—',
                    implode(', ', $h->chain_levels ?? []),
                    optional($h->date_attended)->toDateString(),
                    $tracked ? $a['sessions_attended'].' of '.$a['sessions_scheduled'] : 'Not tracked',
                    $tracked ? $a['hours_attended'].' / '.$a['hours_required'] : '—',
                    $tracked ? $a['absences'] : '—',
                ];
            })->all(),
        ];
    }

    private function documentComplianceData(Request $request): array
    {
        $wanted = $request->string('compliance_status')->toString();

        $rows = $this->trainees($request)->map(function (TraineeProfile $trainee) {
            // Compliance over the trainings that match the filters (all of them when there are none).
            $all = $trainee->trainingHistory->map(fn ($h) => $this->documents->evaluateForTrainingHistory($h)['overall_status']);
            // Imported attendance has no document tracking — leave it out of compliance.
            $statuses = $all->reject(fn ($s) => $s === 'Not Tracked')->values();
            $overall = $all->isEmpty() ? 'No Records'
                : ($statuses->isEmpty() ? 'Not Tracked' : ($statuses->every(fn ($s) => $s === 'Passed') ? 'Passed' : 'Incomplete'));

            return [
                $trainee->full_name,
                $trainee->province,
                $trainee->city_municipality,
                $statuses->count(),
                $statuses->filter(fn ($s) => $s === 'Passed')->count(),
                $overall,
            ];
        })->filter(fn ($row) => $wanted === '' || $row[5] === $wanted)->values();

        return [
            ['Trainee', 'Province', 'City/Municipality', 'Trainings', 'Trainings with All Documents Approved', 'Overall Compliance Status'],
            $rows->all(),
        ];
    }

    private function competencyGapsData(Request $request): array
    {
        $commodityId = $request->filled('commodity_id') ? $request->integer('commodity_id') : null;
        $gapLevel = $request->string('chain_level')->toString();
        $wantedLevel = $request->string('competency_level')->toString();

        $rows = $this->trainees($request)->map(function (TraineeProfile $trainee) use ($commodityId) {
            // Gaps are judged on the trainee's whole training history, not just the filtered trainings.
            $summary = $this->gaps->summarize($trainee->load('trainingHistory.trainingProgram'));
            $commodities = collect($summary['commodities'])->when($commodityId, fn ($c) => $c->where('id', $commodityId));

            return [
                'levels' => $commodities->pluck('competency_level')->filter()->all(),
                'gaps' => $commodityId ? $commodities->flatMap(fn ($c) => $c['gaps'])->unique()->values()->all() : $summary['gaps'],
                'row' => [
                    $trainee->full_name,
                    $trainee->province,
                    $trainee->city_municipality,
                    $commodities->map(fn ($c) => $c['name'].' ('.($c['competency_level'] ?? 'no standard').($c['percent'] !== null ? ', '.$c['percent'].'%' : '').')')->implode('; ') ?: '—',
                    null, // filled below
                    null,
                    $commodities->flatMap(fn ($c) => array_column($c['missing_courses'], 'name'))->implode('; ') ?: '—',
                ],
            ];
        })
            ->filter(fn ($r) => $gapLevel === '' || in_array($gapLevel, $r['gaps'], true))
            ->filter(fn ($r) => $wantedLevel === '' || in_array($wantedLevel, $r['levels'], true))
            ->map(function ($r) {
                $r['row'][4] = implode('; ', $r['gaps']) ?: 'None';
                $r['row'][5] = count($r['gaps']);

                return $r['row'];
            })
            ->values();

        return [
            ['Trainee', 'Province', 'City/Municipality', 'Commodities (Competency Level)', 'Incomplete Chain Levels', 'Gap Count', 'Missing Required Trainings'],
            $rows->all(),
        ];
    }

    private function demographicsData(Request $request): array
    {
        $trainees = $this->trainees($request);

        return [
            ['Full Name', 'Sex', 'Age', 'Province', 'City/Municipality', 'LGU Income Class', 'Educational Level', 'Organization/Affiliation', 'Trainings'],
            $trainees->map(fn (TraineeProfile $t) => [
                $t->full_name, $t->sex, $t->age, $t->province, $t->city_municipality,
                $t->lgu_income_class, $t->educational_level, $t->organization_affiliation, $t->trainingHistory->count(),
            ])->all(),
        ];
    }

    /** Human-readable list of the active filters — printed on the PDF so a report says what it covers. */
    private function filterSummary(Request $request): array
    {
        $parts = [];
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $parts[] = 'Attended '.($request->input('date_from') ?: '…').' to '.($request->input('date_to') ?: '…');
        }
        if ($request->filled('training_program_id')) {
            $parts[] = 'Training: '.(TrainingProgram::withHistorical()->find($request->integer('training_program_id'))?->name ?? '#'.$request->input('training_program_id'));
        }
        if ($request->filled('commodity_id')) {
            $parts[] = 'Commodity: '.(Commodity::find($request->integer('commodity_id'))?->name ?? '#'.$request->input('commodity_id'));
        }
        $labels = ['chain_level' => 'Chain level', 'province' => 'Province', 'city_municipality' => 'City/Municipality', 'sex' => 'Sex',
            'educational_level' => 'Education', 'compliance_status' => 'Compliance', 'competency_level' => 'Competency level'];
        foreach ($labels as $field => $label) {
            if ($request->filled($field)) {
                $parts[] = "{$label}: ".$request->input($field);
            }
        }

        return $parts;
    }

    private function csv(string $filename, array $header, iterable $rows): StreamedResponse
    {
        $callback = function () use ($header, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // so Excel opens names with ñ correctly
            fputcsv($handle, $header);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * A print-ready HTML page (opened in a new tab): the browser's print
     * dialog gives Print and Save as PDF. dompdf needed minutes and gigabytes
     * of memory for the full 2,000+ row reports, so it isn't used here.
     */
    private function pdf(string $title, array $headers, array $rows, string $filename, array $filters = [])
    {
        $logoPath = public_path('images/certificate/logos.png');

        return response()->view('reports.generic-table', [
            'title' => $title,
            'headers' => $headers,
            'rows' => $rows,
            'filters' => $filters,
            'logo' => is_file($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null,
        ])->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
