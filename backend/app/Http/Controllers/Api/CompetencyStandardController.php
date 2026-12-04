<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Commodity;
use App\Models\TrainingCourse;
use App\Models\TrainingProgram;
use App\Services\CompetencyGapAnalysisService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The competency standards: every commodity, its training courses, each
 * course's single chain level and whether it is required. Read publicly
 * (the Competency Framework info page); maintained by officers/admins.
 */
class CompetencyStandardController extends Controller
{
    /** Public. */
    public function index()
    {
        $commodities = Commodity::with(['courses' => fn ($q) => $q->withCount('programs')->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'chain_levels' => TrainingProgram::CHAIN_LEVELS,
            'levels' => [
                ['name' => CompetencyGapAnalysisService::LEVEL_FOUNDATIONAL, 'rule' => 'Less than 50% of the required courses completed'],
                ['name' => CompetencyGapAnalysisService::LEVEL_DEVELOPMENTAL, 'rule' => '50% to 99% of the required courses completed'],
                ['name' => CompetencyGapAnalysisService::LEVEL_ADVANCED, 'rule' => 'All required courses completed — no gaps'],
            ],
            'data' => $commodities->map(fn (Commodity $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'required_chain_levels' => collect(TrainingProgram::CHAIN_LEVELS)
                    ->filter(fn ($level) => $c->courses->where('chain_level', $level)->where('is_required', true)->isNotEmpty())
                    ->values(),
                'courses' => $c->courses->map(fn (TrainingCourse $course) => [
                    'id' => $course->id,
                    'name' => $course->name,
                    'chain_level' => $course->chain_level,
                    'is_required' => $course->is_required,
                    'batches' => $course->programs_count,
                ])->values(),
            ]),
        ]);
    }

    public function storeCommodity(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:commodities,name'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $commodity = Commodity::create($data + ['sort_order' => (int) Commodity::max('sort_order') + 1]);
        $this->changed($request, "Added commodity \"{$commodity->name}\" to the competency standards.");

        return response()->json($commodity, 201);
    }

    public function updateCommodity(Request $request, Commodity $commodity)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('commodities', 'name')->ignore($commodity->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $commodity->update($data);
        $this->changed($request, "Updated commodity \"{$commodity->name}\".");

        return response()->json($commodity);
    }

    /** Only while none of its courses has a training program (batch) — real attendance must keep its commodity. */
    public function destroyCommodity(Request $request, Commodity $commodity)
    {
        $inUse = TrainingProgram::withHistorical()
            ->whereIn('training_course_id', $commodity->courses()->pluck('id'))
            ->exists();
        abort_if($inUse, 422, "{$commodity->name} already has training programs, so it can't be deleted. Mark its courses optional instead.");

        $name = $commodity->name;
        $commodity->delete(); // its courses go with it (cascade)
        $this->changed($request, "Removed commodity \"{$name}\" from the competency standards.");

        return response()->json(['message' => 'Commodity removed.']);
    }

    public function storeCourse(Request $request)
    {
        $data = $this->validateCourse($request);
        $course = TrainingCourse::create($data);
        $this->changed($request, "Added course \"{$course->name}\" ({$course->chain_level}, ".($course->is_required ? 'required' : 'optional').').');

        return response()->json($course, 201);
    }

    public function updateCourse(Request $request, TrainingCourse $course)
    {
        $data = $this->validateCourse($request, $course);
        $course->update($data);

        // Every batch of the course carries the course's single chain level.
        if ($course->wasChanged('chain_level')) {
            $course->programs()->each(fn (TrainingProgram $p) => $p->forceFill(['chain_levels' => [$course->chain_level]])->saveQuietly());
        }

        $this->changed($request, "Updated course \"{$course->name}\" ({$course->chain_level}, ".($course->is_required ? 'required' : 'optional').').');

        return response()->json($course);
    }

    public function destroyCourse(Request $request, TrainingCourse $course)
    {
        abort_if(
            TrainingProgram::withHistorical()->where('training_course_id', $course->id)->exists(),
            422,
            'This course already has training programs. Mark it optional instead of deleting it.'
        );
        $name = $course->name;
        $course->delete();
        $this->changed($request, "Removed course \"{$name}\" from the competency standards.");

        return response()->json(['message' => 'Course removed.']);
    }

    private function validateCourse(Request $request, ?TrainingCourse $course = null): array
    {
        return $request->validate([
            'commodity_id' => ['required', 'integer', 'exists:commodities,id'],
            'name' => ['required', 'string', 'max:255',
                Rule::unique('training_courses', 'name')->where('commodity_id', $request->input('commodity_id'))->ignore($course?->id)],
            'chain_level' => ['required', Rule::in(TrainingProgram::CHAIN_LEVELS)],
            'is_required' => ['required', 'boolean'],
        ]);
    }

    private function changed(Request $request, string $description): void
    {
        CompetencyGapAnalysisService::forgetStandards();
        ActivityLog::record($request->user()->id, 'competency_standards.updated', 'CompetencyStandard', null, $description);
    }
}
