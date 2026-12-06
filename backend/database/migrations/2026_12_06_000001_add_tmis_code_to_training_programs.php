<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The training's TMIS code — issued by ATI's Training Management Information
 * System (a separate system). The Project Officer pastes it here and it is
 * printed on every certificate of that training ("TMIS Code: ATI-13-…").
 * Trainings imported from the dataset already carry it in their description
 * ("Training code: ATI-13-PASS-4WSYM"), so those are filled in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('training_programs', 'tmis_code')) {
            Schema::table('training_programs', function (Blueprint $table) {
                $table->string('tmis_code', 60)->nullable()->after('name');
            });
        }

        foreach (DB::table('training_programs')->whereNull('tmis_code')->whereNotNull('description')->select('id', 'description')->cursor() as $p) {
            if (preg_match('/Training code:\s*(ATI-[A-Za-z0-9-]+)/', $p->description, $m)) {
                DB::table('training_programs')->where('id', $p->id)->update(['tmis_code' => $m[1]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropColumn('tmis_code');
        });
    }
};
