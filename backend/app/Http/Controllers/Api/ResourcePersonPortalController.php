<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RpEvaluation;
use App\Models\TrainingProgram;
use App\Services\RpRankingService;
use App\Support\ResourcePersons;
use Illuminate\Http\Request;

/**
 * Resource Person accounts: the trainings they handle (matched by their name
 * in each training's list of Resource Persons), each training's participants,
 * and how participants rated them — the same figures the RP Rankings use.
 */
class ResourcePersonPortalController extends Controller
{
    /** Names known as Resource Persons — offered when the admin creates an RP account. */
    public function names(RpRankingService $rankings)
    {
        $names = collect($rankings->all()['rps'])->pluck('name')
            ->merge(TrainingProgram::query()->get(['resource_persons', 'resource_person_name'])->flatMap->resourcePersons())
            ->map(fn ($n) => trim((string) $n))
            ->filter(fn ($n) => $n !== '' && ! str_starts_with($n, '#'))
            ->unique(fn ($n) => mb_strtolower($n))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return response()->json(['data' => $names]);
    }

    /** Active Resource Person accounts — the dropdown in the training form. */
    public function accounts()
    {
        $names = \App\Models\User::query()
            ->where('role', \App\Models\User::ROLE_RESOURCE_PERSON)
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique(fn ($n) => mb_strtolower($n))
            ->values();

        return response()->json(['data' => $names]);
    }

    public function me(Request $request, RpRankingService $rankings)
    {
        $name = $request->user()->name;
        $all = $rankings->all();
        $norm = $rankings->normalizeName($name);
        $rp = collect($all['rps'])->first(fn ($r) => collect($r['name_variants'] ?? [$r['name']])->contains(fn ($v) => $rankings->normalizeName($v) === $norm));

        $rank = null;
        if ($rp) {
            $eligible = collect($all['rps'])->filter(fn ($r) => $r['responses'] >= 10)->values();
            $pos = $eligible->search(fn ($r) => $r['key'] === $rp['key']);
            $rank = $pos === false ? null : ['position' => $pos + 1, 'of' => $eligible->count()];
        }

        $programs = $this->programsFor($name)->map(fn (TrainingProgram $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'tmis_code' => $p->tmis_code,
            'start_date' => $p->start_date?->toDateString(),
            'end_date' => $p->end_date?->toDateString(),
            'venue' => $p->venue,
            'status' => $this->statusOf($p),
            'days' => (int) (count($p->sessions()) / 2),
            'participants' => $p->training_history_count,
            'registered' => $p->registrations()->where('status', 'selected')->count(),
            'topics' => $p->topicsFor(ResourcePersons::match($p->resourcePersons(), $name)),
            // Submitted in the portal, plus the imported (paper) evaluations of the same training.
            'my_evaluations' => RpEvaluation::whereHas('trainingHistory', fn ($q) => $q->where('training_program_id', $p->id))
                ->where(fn ($q) => $q->where('resource_person', ResourcePersons::match($p->resourcePersons(), $name))->orWhereNull('resource_person'))
                ->count()
                + ($p->tmis_code ? \Illuminate\Support\Facades\DB::table('historical_rp_evaluations')
                    ->where('training_code', $p->tmis_code)
                    ->whereRaw('LOWER(TRIM(resource_person_name)) = ?', [mb_strtolower(trim($name))])
                    ->count() : 0),
        ])->values();

        return response()->json([
            'name' => $name,
            'trainings' => $programs,
            'rating' => $rp ? [
                ...collect($rp)->only(['responses', 'trainings_count', 'average_rating', 'rating_score', 'comment_score', 'overall_score', 'criteria', 'overall_distribution'])->all(),
                'rank' => $rank,
                'criteria_labels' => RpRankingService::CRITERIA,
                'sample_comments' => $rankings->comments($rp),
                'recent_trainings' => array_slice($rp['trainings'], 0, 15),
            ] : null,
        ]);
    }

    /** One of their trainings: the participants (the master list) and their attendance. */
    public function training(Request $request, TrainingProgram $trainingProgram)
    {
        abort_unless(ResourcePersons::match($trainingProgram->resourcePersons(), $request->user()->name), 403, 'You are not a Resource Person of this training.');

        $histories = $trainingProgram->trainingHistory()->with('trainee')->get()->keyBy('trainee_id');
        $participants = $trainingProgram->registrations()->with('trainee')->get()
            ->map(fn ($r) => ['name' => $r->trainee?->full_name, 'sex' => $r->trainee?->sex, 'city_municipality' => $r->trainee?->city_municipality,
                'organization' => $r->trainee?->organization_affiliation, 'attended' => $histories->has($r->trainee_id), 'status' => $r->status ?? 'selected'])
            ->concat($histories->reject(fn ($h) => $trainingProgram->registrations()->where('trainee_id', $h->trainee_id)->exists())
                ->map(fn ($h) => ['name' => $h->trainee?->full_name, 'sex' => $h->trainee?->sex, 'city_municipality' => $h->trainee?->city_municipality,
                    'organization' => $h->trainee?->organization_affiliation, 'attended' => true, 'status' => 'selected']))
            ->sortBy(fn ($p) => mb_strtolower((string) $p['name']))
            ->values();

        $me = ResourcePersons::match($trainingProgram->resourcePersons(), $request->user()->name);
        $myTopicKeys = collect($trainingProgram->topicsFor($me))->map(fn ($t) => ResourcePersons::topicKey($t['name'] ?? ''))->all();

        return response()->json([
            'id' => $trainingProgram->id,
            'name' => $trainingProgram->name,
            'tmis_code' => $trainingProgram->tmis_code,
            'description' => $trainingProgram->description,
            'start_date' => $trainingProgram->start_date?->toDateString(),
            'end_date' => $trainingProgram->end_date?->toDateString(),
            'venue' => $trainingProgram->venue,
            'status' => $this->statusOf($trainingProgram),
            'hours_per_session' => $trainingProgram->sessionHours(),
            // Morning (8:00–12:00) and afternoon (1:00–5:00) sessions of every training day.
            'sessions' => $trainingProgram->sessions(),
            'resource_persons' => $trainingProgram->resourcePersons(),
            // Every topic of the training, with who delivers it — the RP's own are flagged.
            'topics' => collect($trainingProgram->topics ?? [])->map(fn ($t) => [
                'name' => $t['name'] ?? '',
                'duration' => $t['duration'] ?? null,
                'resource_person' => $t['resource_person'] ?? (count($trainingProgram->resourcePersons()) === 1 ? $trainingProgram->resourcePersons()[0] : null),
                'mine' => in_array(ResourcePersons::topicKey($t['name'] ?? ''), $myTopicKeys, true),
            ])->values(),
            'participants' => $participants,
        ]);
    }

    /**
     * Status by the calendar: Upcoming before the start date, Ongoing during
     * the training, Completed after it; Cancelled when the officer cancelled it.
     */
    private function statusOf(TrainingProgram $p): string
    {
        if ($p->status === 'cancelled') {
            return 'cancelled';
        }
        if (! $p->start_date) {
            return $p->status ?? 'upcoming';
        }
        $today = now()->setTimezone(config('app.local_timezone', 'Asia/Manila'))->toDateString();
        $end = ($p->end_date ?? $p->start_date)->toDateString();

        return $today < $p->start_date->toDateString() ? 'upcoming' : ($today > $end ? 'completed' : 'ongoing');
    }

    private function programsFor(string $name)
    {
        return TrainingProgram::query()
            ->withCount('trainingHistory')
            ->orderByDesc('start_date')
            ->get()
            ->filter(fn (TrainingProgram $p) => ResourcePersons::match($p->resourcePersons(), $name) !== null);
    }
}
