<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrainingProgramRequest;
use App\Http\Resources\TrainingProgramResource;
use App\Models\ActivityLog;
use App\Models\TrainingCourse;
use App\Models\TrainingProgram;
use Illuminate\Http\Request;

class TrainingProgramController extends Controller
{
    public function index(Request $request)
    {
        $query = TrainingProgram::query()->with('trainingCourse.commodity')->withCount(['trainingHistory', 'registrations']);

        if ($request->filled('chain_level')) {
            $query->whereJsonContains('chain_levels', $request->string('chain_level')->toString());
        }

        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.$request->string('q').'%');
        }

        if ($request->filled('commodity_id')) {
            $query->whereHas('trainingCourse', fn ($q) => $q->where('commodity_id', $request->integer('commodity_id')));
        }

        // Tab counts for the status filter, under the other filters but before the status itself is applied.
        $statusCounts = (clone $query)->setEagerLoads([])->toBase()
            ->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $participantsCount = (clone $query)->setEagerLoads([])->has('registrations')->count();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->boolean('has_participants')) {
            $query->has('registrations');
        }

        if ($request->filled('has_attendees')) {
            $request->boolean('has_attendees') ? $query->has('trainingHistory') : $query->doesntHave('trainingHistory');
        }

        // What officers act on comes first: ongoing, then upcoming (soonest
        // first), then anything that already has participants, then the rest
        // newest-first.
        $query->orderByRaw("CASE
                WHEN status = 'ongoing' THEN 0
                WHEN status = 'upcoming' THEN 1
                WHEN registrations_count > 0 THEN 2
                ELSE 3 END")
            ->orderByRaw("CASE WHEN status IN ('ongoing', 'upcoming') THEN start_date END ASC")
            ->orderByDesc('start_date');

        $trainings = $query->paginate(min((int) $request->input('per_page', 15), 100) ?: 15);

        return TrainingProgramResource::collection($trainings)->additional([
            'status_counts' => [
                ...collect(TrainingProgram::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($statusCounts[$s] ?? 0)])->all(),
                'all' => (int) $statusCounts->sum(),
                'has_participants' => $participantsCount,
            ],
        ]);
    }

    public function upcoming(Request $request)
    {
        $trainings = TrainingProgram::query()
            ->whereIn('status', ['upcoming', 'ongoing'])
            ->where('start_date', '>=', now()->subDay())
            ->orderBy('start_date')
            ->get();

        return TrainingProgramResource::collection($trainings);
    }

    public function store(TrainingProgramRequest $request)
    {
        $training = TrainingProgram::create([
            ...$this->withCourseLevel($request->validated()),
            'created_by' => $request->user()->id,
        ]);

        ActivityLog::record($request->user()->id, 'training_program.created', 'TrainingProgram', $training->id, "Created training program \"{$training->name}\".");

        return new TrainingProgramResource($training);
    }

    public function show(TrainingProgram $trainingProgram)
    {
        $trainingProgram->loadCount(['trainingHistory', 'registrations']);

        return new TrainingProgramResource($trainingProgram);
    }

    public function update(TrainingProgramRequest $request, TrainingProgram $trainingProgram)
    {
        $trainingProgram->update($this->withCourseLevel($request->validated()));
        if ($trainingProgram->digital_documents) {
            app(\App\Services\DigitalDocumentService::class)->syncProgram($trainingProgram->id);
        }

        ActivityLog::record($request->user()->id, 'training_program.updated', 'TrainingProgram', $trainingProgram->id, "Updated training program \"{$trainingProgram->name}\".");

        return new TrainingProgramResource($trainingProgram);
    }

    /** A program linked to a course always carries that course's single chain level. */
    private function withCourseLevel(array $data): array
    {
        if (! empty($data['training_course_id'])) {
            $data['chain_levels'] = [TrainingCourse::findOrFail($data['training_course_id'])->chain_level];
        }

        return $this->withResourcePersons($data);
    }

    /**
     * Keep the RP list, each topic's RP, and the printable "A; B; C" text in
     * step. A form that still sends only `resource_person_name` gets it split
     * into the list.
     */
    private function withResourcePersons(array $data): array
    {
        if (array_key_exists('resource_persons', $data)) {
            $names = \App\Support\ResourcePersons::split(implode(';', $data['resource_persons'] ?? []));
        } elseif (array_key_exists('resource_person_name', $data)) {
            $names = \App\Support\ResourcePersons::split($data['resource_person_name']);
        } else {
            return $data;
        }

        $data['resource_persons'] = $names ?: null;
        $data['resource_person_name'] = \App\Support\ResourcePersons::join($names);

        if (array_key_exists('topics', $data)) {
            $data['topics'] = collect($data['topics'] ?? [])->map(fn ($t) => [
                'name' => trim($t['name']),
                'duration' => isset($t['duration']) && trim((string) $t['duration']) !== '' ? trim($t['duration']) : null,
                // A single-RP training gives every topic to that RP; otherwise it must be one of the RPs.
                'resource_person' => count($names) === 1 ? $names[0] : \App\Support\ResourcePersons::match($names, $t['resource_person'] ?? null),
            ])->values()->all() ?: null;
        }

        return $data;
    }

    public function destroy(Request $request, TrainingProgram $trainingProgram)
    {
        $name = $trainingProgram->name;
        $trainingProgram->delete();

        ActivityLog::record($request->user()->id, 'training_program.deleted', 'TrainingProgram', $trainingProgram->id, "Deleted training program \"{$name}\".");

        return response()->json(['message' => 'Training program deleted.']);
    }
}
