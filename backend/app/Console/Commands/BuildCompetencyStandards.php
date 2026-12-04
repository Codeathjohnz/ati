<?php

namespace App\Console\Commands;

use App\Models\Commodity;
use App\Models\TrainingCourse;
use App\Models\TrainingProgram;
use App\Services\CompetencyGapAnalysisService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Drafts the competency standards from the training programs ATI-RTC XIII
 * has actually run: each program's title tells its commodity, the course it
 * is a batch of ("… Batch 3", "… - Batch II" stripped; "Phase I/II" kept,
 * since phases are different courses) and its single chain level. Courses
 * run more than once are treated as core (required); one-off courses as
 * optional — unless a commodity has no recurring course, in which case all
 * of its courses are required. Officers confirm or adjust the draft on the
 * Competency Standards page. Only touches programs not yet linked to a
 * course, so it is safe to re-run.
 */
class BuildCompetencyStandards extends Command
{
    protected $signature = 'competency:build-standards {--dry-run : Show the grouping without saving}';

    protected $description = 'Draft commodities and training courses from existing training programs and link each program to its course';

    /** First match wins — order matters (e.g. coconut-based farming systems before cacao/chicken). */
    public const COMMODITY_RULES = [
        'Mushroom' => ['mushroom', 'kabute'],
        'Coconut' => ['coconut', 'copra', 'coco ', 'cfidp', 'glow with coco'],
        'Cacao' => ['cacao', 'cocoa', 'kakaw', 'bean to bar'],
        'Coffee' => ['coffee'],
        'Rice' => ['rice', 'palay', 'riceguard', 'palaycheck', 'palayamanan', 'ipdm', 'integrated pest and disease'],
        'Corn' => ['corn'],
        'Cassava' => ['cassava'],
        'Banana' => ['banana'],
        'Abaca' => ['abaca'],
        'Vegetables' => ['vegetable', 'onion', 'bombay', 'urban gardening', 'peri-urban', 'harvest to opportunities'],
        'Duck' => ['duck', 'mallard', 'itik'],
        'Chicken & Eggs' => ['chicken', 'manok', 'layer', 'poultry', 'egg'],
        'Goat' => ['goat'],
        'Beef & Dairy Cattle' => ['cattle', 'beef', 'dairy'],
        'Swine' => ['swine', 'hog', 'pig', 'inspire'],
        'Livestock (General)' => ['livestock', 'feednovation', 'feed', 'meat'],
        'Bees & Honey' => ['beekeeping', 'honey', 'bee '],
        'Organic Agriculture' => ['organic', 'pgs', 'participatory guarantee', 'soil regeneration', 'regenerative', 'biodiversity', 'working with nature', 'np-sagip', 'np- sagip', 'sagip saka'],
        'Agricultural Extension & Capability Building' => ['extension', 'baec', 'resource person', 'farmer-scientist', 'farmer scientist', 'fstp', 'digital farmers', 'farm learn',
            'ppme', 'planning, monitoring', 'leadership', '4-h', 'scholarship', 'phileasnet', 'technology forum', 'techno forum', 'climate', 'green skills', 'administrative readiness', 'cluster development', 'mid-year assessment'],
        'Agri-Enterprise & Marketing' => ['business', 'enterprise', 'market', 'organizational strengthening', 'product development', 'shared processing'],
    ];

    public const FALLBACK_COMMODITY = 'General Agriculture';

    public function handle(): int
    {
        $programs = TrainingProgram::whereNull('training_course_id')->orderBy('start_date')->get();
        $this->info("Programs without a course: {$programs->count()}");

        $plan = [];
        foreach ($programs as $program) {
            $course = self::courseName($program->name);
            $commodity = self::commodityFor($program->name);
            $level = self::chainLevelFor($program, $course);
            $key = $commodity.'|'.self::courseKey($course);
            $plan[$key] ??= ['commodity' => $commodity, 'names' => [], 'levels' => [], 'programs' => []];
            $plan[$key]['names'][] = $course;
            $plan[$key]['levels'][] = $level;
            $plan[$key]['programs'][] = $program;
        }

        // Show the most common spelling of each course (ties → the longer, more descriptive one).
        foreach ($plan as &$p) {
            $names = array_count_values($p['names']);
            uksort($names, fn ($a, $b) => [$names[$b], mb_strlen($b)] <=> [$names[$a], mb_strlen($a)]);
            $p['course'] = array_key_first($names);
        }
        unset($p);

        // A course's chain level is its batches' most common level.
        foreach ($plan as &$p) {
            $counts = array_count_values($p['levels']);
            arsort($counts);
            $p['level'] = array_key_first($counts);
        }
        unset($p);

        // Required: recurring courses (run 2+ times), or every course of a commodity with no recurring course.
        $recurring = collect($plan)->groupBy('commodity')->map(fn ($c) => $c->contains(fn ($p) => count($p['programs']) > 1));
        foreach ($plan as &$p) {
            $p['required'] = count($p['programs']) > 1 || ! $recurring[$p['commodity']];
        }
        unset($p);

        $byCommodity = collect($plan)->sortBy(['commodity', 'level', 'course'])->groupBy('commodity');
        foreach ($byCommodity as $commodity => $courses) {
            $this->line('');
            $this->line("<options=bold>{$commodity}</>");
            foreach ($courses as $c) {
                $this->line(sprintf('  [%-12s] %s %s (%d batch%s)', $c['level'], $c['required'] ? '★' : '·', $c['course'], count($c['programs']), count($c['programs']) === 1 ? '' : 'es'));
            }
        }

        if ($this->option('dry-run')) {
            $this->comment("\nDry run — nothing saved. ★ = required, · = optional.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plan) {
            $order = array_flip(array_keys(self::COMMODITY_RULES));
            foreach ($plan as $p) {
                $commodity = Commodity::firstOrCreate(['name' => $p['commodity']], ['sort_order' => $order[$p['commodity']] ?? 99]);
                $course = TrainingCourse::firstOrCreate(
                    ['commodity_id' => $commodity->id, 'name' => $p['course']],
                    ['chain_level' => $p['level'], 'is_required' => $p['required']]
                );
                foreach ($p['programs'] as $program) {
                    // One chain level per training — the course's.
                    $program->forceFill(['training_course_id' => $course->id, 'chain_levels' => [$course->chain_level]])->saveQuietly();
                }
            }
        });

        CompetencyGapAnalysisService::forgetStandards();
        $this->info("\nSaved. Review them on the Competency Standards page.");

        return self::SUCCESS;
    }

    /** "Kumikitang Patok…: Seminar on Layer Chicken Production and Management Batch 5" → "Seminar on Layer Chicken Production and Management". */
    public static function courseName(string $title): string
    {
        $t = preg_replace('/\s+/', ' ', trim($title));
        $t = str_ireplace(['Trainining', 'Trainng', 'Traning'], 'Training', $t);
        $t = preg_replace('/[“”"]/u', '', $t);

        // Drop a catchy tagline before the colon when the real title follows it.
        if (preg_match('/^[^:]{3,90}:\s*(.+)$/u', $t, $m) && preg_match('/\b(training|seminar|course|forum|orientation|workshop|briefing)\b/i', $m[1])) {
            $t = $m[1];
        }

        // Keep the phase (Phase I ≠ Phase II); drop batch numbers and the chain-level / category tags.
        $phase = null;
        if (preg_match('/\bPhase\s*(I{1,3}|IV|[1-4])\b/i', $t, $m)) {
            $phase = 'Phase '.strtoupper(str_replace(['1', '2', '3', '4'], ['I', 'II', 'III', 'IV'], $m[1]));
        }
        $t = preg_replace('/\((?:[^()]*\b(?:batch|phase|production|processing|marketing|consumption|across|social technology|post-?harvest|rice techno forum|product development)\b[^()]*)\)/i', ' ', $t);
        $t = preg_replace('/[-–,]?\s*\b(?:\d+(?:st|nd|rd|th)\s+)?batch\s*(?:[0-9]+|[IVX]+)?\b/i', ' ', $t);
        $t = preg_replace('/[-–,]?\s*\bPhase\s*(?:I{1,3}|IV|[1-4])\b/i', ' ', $t);
        $t = preg_replace('/\s+[-–]\s*$/u', '', preg_replace('/\s+/', ' ', trim($t, " \t-–,")));
        $t = preg_replace('/\s*\(\s*\)\s*/', ' ', $t);
        $t = preg_replace('/\s*\([^()]*$/u', '', $t);          // "(Social Technology" cut off by the export
        $t = preg_replace('/(\w)\s+-\s+(\w)/u', '$1-$2', $t); // "Coconut - Coffee" → "Coconut-Coffee"

        return trim(trim($t).($phase ? " – {$phase}" : ''));
    }

    /** Grouping key: ignores acronyms in parentheses, "Training on"/"Seminar on", and "under the … Program". */
    public static function courseKey(string $course): string
    {
        $k = mb_strtolower($course);
        $k = preg_replace('/\s*\([a-z0-9&\-\s]{2,12}\)/u', '', $k);
        $k = preg_replace('/\s+under the\s+.*?program(?=\s*–|$)/u', '', $k);
        $k = preg_replace('/^(hands-on |basic )?(training|seminar|course)( on)? /u', '', $k);
        // The commodity is already part of the group, so "IPDM for Rice Production" = "IPDM",
        // "Coffee Nursery Establishment…" = "Nursery Establishment… for Coffee".
        $k = preg_replace('/\s+for (rice|coconut|cacao|coffee|banana|corn)( production)?$/u', '', $k);
        $k = preg_replace('/^(rice|coconut|cacao|coffee) (nursery)/u', '$2', $k);

        return trim(preg_replace('/[^a-z0-9ñ–]+/u', ' ', $k));
    }

    public static function commodityFor(string $title): string
    {
        $lower = ' '.mb_strtolower($title).' ';
        foreach (self::COMMODITY_RULES as $commodity => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($lower, $keyword)) {
                    return $commodity;
                }
            }
        }

        return self::FALLBACK_COMMODITY;
    }

    /**
     * The program's single chain level: ATI's own tag in the title wins
     * ("… (Processing)"), then what the course itself is about, then the
     * level already on the program, then Production.
     */
    public static function chainLevelFor(TrainingProgram $program, ?string $course = null): string
    {
        if (preg_match('/\((production|post-?harvest|processing|marketing|consumption)\)/i', $program->name, $m)) {
            $tag = strtolower(str_replace('-', '', $m[1]));

            return $tag === 'postharvest' ? 'Post-Harvest' : ucfirst($tag);
        }

        $lower = mb_strtolower($course ?? $program->name);
        $inferred = match (true) {
            str_contains($lower, 'post-harvest') || str_contains($lower, 'postharvest') => 'Post-Harvest',
            (bool) preg_match('/processing|fermentation|by-products|bean to bar|cosmetic/', $lower) => 'Processing',
            (bool) preg_match('/market|business|enterprise/', $lower) => 'Marketing',
            (bool) preg_match('/consumption|meat inspection|food safety/', $lower) => 'Consumption',
            str_contains($lower, 'production') => 'Production',
            default => null,
        };
        if ($inferred) {
            return $inferred;
        }

        $levels = array_values($program->chain_levels ?? []);

        return count($levels) === 1 ? $levels[0] : 'Production';
    }
}
