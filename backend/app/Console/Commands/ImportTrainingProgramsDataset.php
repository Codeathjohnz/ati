<?php

namespace App\Console\Commands;

use App\Models\TrainingProgram;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Builds real (non-historical) Training Programs out of the RP evaluation
 * report exports: one program per distinct Training Code, with its delivery
 * date range, resource persons and topics discussed. The exports carry no
 * chain-level column, so it's read from the "(Production)"-style tag ATI
 * appends to most titles, falling back to keywords in the title.
 */
class ImportTrainingProgramsDataset extends Command
{
    protected $signature = 'import:training-programs
        {dir : Directory containing the RP evaluation xlsx files}
        {--officer= : Username of the project officer recorded as creator (defaults to the first project officer)}
        {--replace : Delete every existing non-historical training program first (cascades to its history, tests, confirmations and certificates)}';

    protected $description = 'Create training programs from the RP evaluation dataset (one per training code)';

    private const MAX_TOPICS = 40;

    private const TAGGED_LEVELS = [
        'production' => ['Production'],
        'post-harvest' => ['Post-Harvest'],
        'postharvest' => ['Post-Harvest'],
        'processing' => ['Processing'],
        'marketing' => ['Marketing'],
        'consumption' => ['Consumption'],
        'across' => TrainingProgram::CHAIN_LEVELS,
    ];

    /** Checked in order; first match wins. */
    private const KEYWORD_LEVELS = [
        'Post-Harvest' => ['post-harvest', 'postharvest', 'post harvest'],
        'Processing' => ['processing', 'fermentation', 'by-products', 'cosmetic', 'copra', 'product development', 'bean to bar'],
        'Consumption' => ['nutrition', 'meat inspection', 'consumption'],
        'Marketing' => ['business', 'market', 'enterprise'],
    ];

    public function handle(): int
    {
        $dir = rtrim($this->argument('dir'), '/\\');
        if (! is_dir($dir)) {
            $this->error("Directory not found: {$dir}");

            return self::FAILURE;
        }

        $officer = $this->option('officer')
            ? User::where('username', $this->option('officer'))->first()
            : User::where('role', 'project_officer')->orderBy('id')->first();
        if (! $officer) {
            $this->error('No project officer found to record as the programs\' creator.');

            return self::FAILURE;
        }

        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        $trainings = [];
        foreach (glob($dir.'/*.xlsx') as $file) {
            $this->line('  reading '.basename($file));
            $this->collect($file, $trainings);
        }

        $today = Carbon::today();
        $created = 0;

        DB::transaction(function () use ($trainings, $officer, $today, &$created) {
            if ($this->option('replace')) {
                $deleted = TrainingProgram::query()->get()->each->delete()->count();
                $this->warn("  Deleted {$deleted} existing training program(s).");
            }

            foreach ($trainings as $code => $t) {
                arsort($t['titles']);
                $name = mb_substr(array_key_first($t['titles']), 0, 255);
                sort($t['dates']);
                $start = Carbon::parse($t['dates'][0]);
                $end = Carbon::parse(end($t['dates']));

                $exists = TrainingProgram::where('description', 'like', "Training code: {$code}%")->exists();
                if ($exists) {
                    continue;
                }

                TrainingProgram::create([
                    'name' => $name,
                    'description' => "Training code: {$code}\nImported from the ATI-Caraga RP evaluation reports.",
                    'resource_person_name' => mb_substr(implode('; ', array_values($t['rps'])), 0, 255) ?: null,
                    'topics' => array_slice(array_values($t['topics']), 0, self::MAX_TOPICS) ?: null,
                    'chain_levels' => $this->chainLevels($name),
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'status' => $end->lt($today) ? 'completed' : ($start->gt($today) ? 'upcoming' : 'ongoing'),
                    'is_posted' => false,
                    'created_by' => $officer->id,
                    'is_historical' => false,
                ]);
                $created++;
            }
        });

        $this->info("Created {$created} training program(s) from ".count($trainings).' training codes.');

        return self::SUCCESS;
    }

    private function collect(string $file, array &$trainings): void
    {
        $rows = IOFactory::load($file)->getActiveSheet()->toArray(null, false, false, false);
        $header = array_map(fn ($h) => trim((string) $h), array_shift($rows) ?? []);
        $col = array_flip($header);

        foreach ($rows as $row) {
            $code = strtoupper(trim((string) ($row[$col['Training Code']] ?? '')));
            $date = $this->parseDate($row[$col['Delivery Date']] ?? null);
            if ($code === '' || $date === null) {
                continue;
            }

            $t = &$trainings[$code];
            $t ??= ['titles' => [], 'dates' => [], 'rps' => [], 'topics' => []];

            $title = preg_replace('/\s+/', ' ', trim((string) ($row[$col['Training Title']] ?? '')));
            if ($title !== '') {
                $t['titles'][$title] = ($t['titles'][$title] ?? 0) + 1;
            }
            $t['dates'][$date] = $date;

            $rp = preg_replace('/\s+/', ' ', trim((string) ($row[$col['Resource Person Name']] ?? '')));
            if ($rp !== '' && ! in_array(strtolower($rp), ['n/a', 'none', 'not indicated'], true)) {
                $t['rps'][mb_strtolower($rp)] ??= $rp;
            }

            if (isset($col['Topics Discussed'])) {
                $topic = preg_replace('/\s+/', ' ', trim((string) ($row[$col['Topics Discussed']] ?? '')));
                if ($topic !== '' && ! in_array(strtolower($topic), ['n/a', 'none'], true)) {
                    $t['topics'][mb_strtolower($topic)] ??= $this->splitTopic($topic);
                }
            }
            unset($t);
        }

        foreach ($trainings as &$t) {
            $t['dates'] = array_values($t['dates']);
        }
    }

    /** "Module 2: Egg Production (2 hrs)" → name + duration */
    private function splitTopic(string $topic): array
    {
        if (preg_match('/^(.*?)\s*\(\s*([\d.]+\s*(?:hrs?|hours?|mins?|minutes?))\s*\)\s*$/i', $topic, $m) && $m[1] !== '') {
            return ['name' => mb_substr($m[1], 0, 255), 'duration' => $m[2]];
        }

        return ['name' => mb_substr($topic, 0, 255), 'duration' => null];
    }

    /** @return string[] */
    private function chainLevels(string $title): array
    {
        $lower = mb_strtolower($title);

        if (preg_match_all('/\(([^()]+)\)/', $lower, $m)) {
            foreach (array_reverse($m[1]) as $tag) {
                $tag = trim($tag);
                if (isset(self::TAGGED_LEVELS[$tag])) {
                    return self::TAGGED_LEVELS[$tag];
                }
            }
        }

        foreach (self::KEYWORD_LEVELS as $level => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($lower, $keyword)) {
                    return [$level];
                }
            }
        }

        return ['Production'];
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return is_numeric($value)
                ? ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d')
                : Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
