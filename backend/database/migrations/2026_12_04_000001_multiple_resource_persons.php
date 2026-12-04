<?php

use App\Support\ResourcePersons;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A training can have several Resource Persons, each with their own topics,
 * and a participant evaluates each RP separately (5 RPs → 5 evaluations).
 *
 * - training_programs.resource_persons: ["Name", …]; each topic gets a
 *   `resource_person`. Backfilled from the old "A; B; C" text, and topics are
 *   matched to their RP using the RP evaluation dataset (which records the RP
 *   of every topic).
 * - rp_evaluations.resource_person: which RP the evaluation is for; unique per
 *   attendance + RP instead of per attendance. Existing evaluations are
 *   attributed when their training has exactly one RP; otherwise they stay
 *   null (a whole-training evaluation from before this change).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('training_programs', 'resource_persons')) {
            Schema::table('training_programs', function (Blueprint $table) {
                $table->json('resource_persons')->nullable()->after('resource_person_name');
            });
        }

        if (! Schema::hasColumn('rp_evaluations', 'resource_person')) {
            Schema::table('rp_evaluations', function (Blueprint $table) {
                $table->string('resource_person')->nullable()->after('training_history_id');
            });
            Schema::table('rp_evaluations', function (Blueprint $table) {
                // The foreign key needs an index of its own before the unique one goes.
                $table->index('training_history_id', 'rp_evaluations_history_idx');
            });
            Schema::table('rp_evaluations', function (Blueprint $table) {
                $table->dropUnique('rp_evaluations_training_history_id_unique');
                $table->unique(['training_history_id', 'resource_person'], 'rp_evaluations_history_rp_unique');
            });
        }

        $this->backfillPrograms();
        $this->backfillEvaluations();
    }

    private function backfillPrograms(): void
    {
        // Topic → RP per training code, from the dataset (when it was imported).
        $topicRp = [];
        if (Schema::hasTable('historical_rp_topic_evaluations')) {
            foreach (DB::table('historical_rp_topic_evaluations')
                ->whereNotNull('training_code')->whereNotNull('topic')->whereNotNull('resource_person_name')
                ->select('training_code', 'topic', 'resource_person_name')->distinct()->cursor() as $row) {
                $topicRp[strtoupper(trim($row->training_code))][ResourcePersons::topicKey($row->topic)] ??= trim($row->resource_person_name);
            }
        }

        foreach (DB::table('training_programs')->select('id', 'description', 'resource_person_name', 'topics')->cursor() as $p) {
            $names = ResourcePersons::split($p->resource_person_name);
            $code = preg_match('/Training code:\s*(\S+)/', (string) $p->description, $m) ? strtoupper($m[1]) : null;

            $topics = collect(json_decode((string) $p->topics, true) ?: [])->map(function ($t) use ($names, $code, $topicRp) {
                $rp = $t['resource_person'] ?? null;
                $rp ??= count($names) === 1 ? $names[0] : null;
                if ($rp === null && $code) {
                    $rp = ResourcePersons::match($names, $topicRp[$code][ResourcePersons::topicKey($t['name'] ?? '')] ?? null);
                }

                return ['name' => $t['name'] ?? '', 'duration' => $t['duration'] ?? null, 'resource_person' => $rp];
            })->values()->all();

            DB::table('training_programs')->where('id', $p->id)->update([
                'resource_persons' => $names ? json_encode($names) : null,
                'topics' => $topics ? json_encode($topics) : null,
            ]);
        }
    }

    private function backfillEvaluations(): void
    {
        $rows = DB::table('rp_evaluations as e')
            ->join('training_history as h', 'h.id', '=', 'e.training_history_id')
            ->join('training_programs as p', 'p.id', '=', 'h.training_program_id')
            ->whereNull('e.resource_person')
            ->select('e.id', 'p.resource_persons')
            ->get();

        foreach ($rows as $row) {
            $names = json_decode((string) $row->resource_persons, true) ?: [];
            if (count($names) === 1) {
                DB::table('rp_evaluations')->where('id', $row->id)->update(['resource_person' => $names[0]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('rp_evaluations', function (Blueprint $table) {
            $table->dropUnique('rp_evaluations_history_rp_unique');
            $table->unique('training_history_id');
            $table->dropIndex('rp_evaluations_history_idx');
            $table->dropColumn('resource_person');
        });
        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropColumn('resource_persons');
        });
    }
};
