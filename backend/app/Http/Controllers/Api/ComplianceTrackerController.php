<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentSubmission;
use App\Models\RequiredDocument;
use App\Models\TrainingHistory;
use App\Services\DocumentComplianceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Document Status Tracker (objective 2): for every training a trainee
 * attended, the status of each required post-training document, how many are
 * approved, and the computed overall compliance — Passed only when every
 * required document is approved by an officer, otherwise Incomplete.
 * Imported records (paper era) are left out: their documents were not tracked.
 */
class ComplianceTrackerController extends Controller
{
    public function index(Request $request, DocumentComplianceService $compliance)
    {
        $required = RequiredDocument::where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name']);
        $requiredCount = $required->count();

        // Approved required documents per attendance record, in SQL — used for the counts and the status filter.
        $approved = DocumentSubmission::query()
            ->select('training_history_id', DB::raw('COUNT(*) as approved'))
            ->where('review_status', DocumentSubmission::REVIEW_APPROVED)
            ->whereIn('required_document_id', $required->pluck('id'))
            ->groupBy('training_history_id');

        $base = TrainingHistory::query()
            ->where(fn ($q) => $q->whereNull('training_history.source')->orWhere('training_history.source', '<>', 'rp_evaluation_dataset'))
            ->where('training_history.is_historical', false)
            ->leftJoinSub($approved, 'ap', 'ap.training_history_id', '=', 'training_history.id')
            ->join('trainee_profiles', 'trainee_profiles.id', '=', 'training_history.trainee_id')
            ->join('training_programs', 'training_programs.id', '=', 'training_history.training_program_id')
            ->when($request->filled('training_program_id'), fn ($q) => $q->where('training_history.training_program_id', $request->integer('training_program_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search').'%';
                $q->where(fn ($q) => $q->where('trainee_profiles.first_name', 'like', $term)
                    ->orWhere('trainee_profiles.last_name', 'like', $term)
                    ->orWhere('training_programs.name', 'like', $term));
            });

        $passedCondition = fn ($q) => $q->whereRaw('COALESCE(ap.approved, 0) >= ?', [$requiredCount]);
        $summary = [
            'records' => (clone $base)->count(),
            'passed' => $requiredCount ? (clone $base)->where($passedCondition)->count() : 0,
        ];
        $summary['incomplete'] = $summary['records'] - $summary['passed'];
        $summary['compliance_rate'] = $summary['records'] ? round($summary['passed'] / $summary['records'] * 100, 1) : null;

        $rows = (clone $base)
            ->when($request->input('status') === 'Passed', $passedCondition)
            ->when($request->input('status') === 'Incomplete', fn ($q) => $q->whereRaw('COALESCE(ap.approved, 0) < ?', [$requiredCount]))
            ->select('training_history.*')
            ->with(['trainee', 'trainingProgram'])
            ->orderByDesc('training_history.date_attended')
            ->orderBy('trainee_profiles.last_name')
            ->paginate(min(max((int) $request->input('per_page', 25), 5), 100));

        $data = collect($rows->items())->map(function (TrainingHistory $h) use ($compliance) {
            $result = $compliance->evaluateForTrainingHistory($h);
            $docs = collect($result['documents']);
            $done = $docs->where('review_status', DocumentSubmission::REVIEW_APPROVED)->count();

            return [
                'training_history_id' => $h->id,
                'trainee' => ['id' => $h->trainee_id, 'name' => $h->trainee?->full_name],
                'training' => ['id' => $h->training_program_id, 'name' => $h->trainingProgram?->name],
                'date_attended' => $h->date_attended?->toDateString(),
                'documents' => $docs->mapWithKeys(fn ($d) => [$d['code'] => [
                    'review_status' => $d['submitted'] || $d['review_status'] !== 'pending' ? $d['review_status'] : 'missing',
                    'date_submitted' => $d['date_submitted'],
                ]])->all(),
                'approved' => $done,
                'total' => $docs->count(),
                'percent' => $docs->count() ? round($done / $docs->count() * 100) : 0,
                'status' => $result['overall_status'],
            ];
        });

        return response()->json([
            'required_documents' => $required,
            'summary' => $summary,
            'data' => $data,
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }
}
