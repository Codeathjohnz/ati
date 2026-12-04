<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\RpRankingService;
use Illuminate\Http\Request;

/** Administrator: Resource Persons ranked by trainee ratings and comments. */
class RpRankingController extends Controller
{
    public function index(Request $request, RpRankingService $rankings)
    {
        $validated = $request->validate([
            'min_responses' => ['nullable', 'integer', 'min:1', 'max:500'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $min = $validated['min_responses'] ?? 10;
        $search = mb_strtolower(trim($validated['search'] ?? ''));

        $data = $rankings->all();
        $rank = 0;
        $rows = [];
        foreach ($data['rps'] as $rp) {
            $eligible = $rp['responses'] >= $min;
            $rows[] = [
                'rank' => $eligible ? ++$rank : null,
                ...collect($rp)->only([
                    'key', 'name', 'codes', 'responses', 'trainings_count', 'latest_training', 'average_rating',
                    'rating_score', 'comment_score', 'overall_score', 'net_sentiment', 'comments', 'sources',
                ])->all(),
            ];
        }

        // Ranked first (in rank order), then the ones with too few responses.
        usort($rows, fn ($a, $b) => [$a['rank'] === null, $a['rank'] ?? 0, -$b['responses']] <=> [$b['rank'] === null, $b['rank'] ?? 0, -$a['responses']]);

        if ($search !== '') {
            $rows = array_values(array_filter($rows, fn ($r) => str_contains(mb_strtolower($r['name']), $search)
                || collect($r['codes'])->contains(fn ($c) => str_contains(mb_strtolower($c), $search))));
        }

        return response()->json([
            'generated_at' => $data['generated_at'],
            'global_average_rating' => $data['global_average_rating'],
            'weights' => $data['weights'],
            'min_responses' => $min,
            'ranked_count' => $rank,
            'data' => $rows,
        ]);
    }

    public function show(string $key, RpRankingService $rankings)
    {
        $all = $rankings->all();
        $rp = collect($all['rps'])->firstWhere('key', $key);
        abort_unless($rp, 404, 'Resource Person not found.');

        return response()->json([
            ...$rp,
            'criteria_labels' => RpRankingService::CRITERIA,
            'criteria_average' => $all['criteria_average'],
            'sample_comments' => $rankings->comments($rp),
        ]);
    }
}
