<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluation-form checklist per training (which of the four ATI forms its
 * participants must fill) and the answers to the three forms that don't
 * have their own table (the RP evaluation keeps rp_evaluations).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_programs', function (Blueprint $table) {
            // e.g. ["rp_evaluation","overall_evaluation"]; null = the default (RP evaluation only).
            $table->json('required_evaluations')->nullable()->after('topics');
        });

        // Existing trainings keep what they required before: the RP evaluation.
        DB::table('training_programs')->update(['required_evaluations' => json_encode(['rp_evaluation'])]);

        Schema::create('training_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('trainee_profiles')->cascadeOnDelete();
            $table->foreignId('training_history_id')->constrained('training_history')->cascadeOnDelete();
            $table->string('form', 40); // learnings_insights | participant_feedback | overall_evaluation
            $table->json('answers');
            $table->timestamps();

            $table->unique(['training_history_id', 'form']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_evaluations');
        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropColumn('required_evaluations');
        });
    }
};
