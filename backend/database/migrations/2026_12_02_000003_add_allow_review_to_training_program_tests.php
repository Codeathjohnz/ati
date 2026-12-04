<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Project Officer decides per test whether trainees may review their
 * answers (and see the correct ones) after submitting. Off by default —
 * pre- and post-tests often share questions, so revealing the pre-test key
 * early would give away the post-test.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_program_tests', function (Blueprint $table) {
            $table->boolean('allow_review')->default(false)->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('training_program_tests', function (Blueprint $table) {
            $table->dropColumn('allow_review');
        });
    }
};
