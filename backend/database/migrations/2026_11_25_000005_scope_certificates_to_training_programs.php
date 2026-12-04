<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The certificate gate moves from "all 5 chain levels complete, one
 * certificate ever" to "registration + attendance + pre-test + post-test +
 * evaluation complete for a specific training program" — so a trainee can
 * now earn more than one certificate, one per program. Existing
 * certificates (training_program_id left null) stay valid; a null doesn't
 * collide with the new composite unique constraint since SQL treats each
 * null as distinct.
 */
return new class extends Migration
{
    public function up(): void
    {
        // On MySQL the trainee_id foreign key depends on the old unique
        // index, so the composite index (which also leads with trainee_id)
        // must exist before the old one can be dropped.
        //
        // An earlier version of this migration dropped the old index first,
        // which failed on MySQL *after* the column had already been added
        // (MySQL DDL isn't transactional) — leaving deployed databases with
        // a bare training_program_id column and no FK. Pick up from there.
        $columnExists = Schema::hasColumn('certificates', 'training_program_id');

        Schema::table('certificates', function (Blueprint $table) use ($columnExists) {
            if ($columnExists) {
                $table->foreign('training_program_id')
                    ->references('id')->on('training_programs')->cascadeOnDelete();
            } else {
                $table->foreignId('training_program_id')->nullable()->after('trainee_id')
                    ->constrained('training_programs')->cascadeOnDelete();
            }
            $table->unique(['trainee_id', 'training_program_id']);
        });
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropUnique(['trainee_id']);
        });
    }

    public function down(): void
    {
        Schema::table('certificates', function (Blueprint $table) {
            $table->unique('trainee_id');
        });
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropForeign(['training_program_id']);
            $table->dropUnique(['trainee_id', 'training_program_id']);
            $table->dropColumn('training_program_id');
        });
    }
};
