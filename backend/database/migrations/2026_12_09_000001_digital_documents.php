<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A per-training "digital documents only" switch, and a place to keep a
 * Re-Entry Plan filled in online (instead of an uploaded file).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('training_programs', 'digital_documents')) {
            Schema::table('training_programs', function (Blueprint $table) {
                $table->boolean('digital_documents')->default(false)->after('required_evaluations');
            });
        }
        if (! Schema::hasColumn('document_submissions', 'answers')) {
            Schema::table('document_submissions', function (Blueprint $table) {
                $table->json('answers')->nullable()->after('attachment_original_name');
            });
        }

        // Complete the Attendance/Evaluation Forms of everyone who already
        // checked in by QR and evaluated online before this existed.
        \App\Models\TrainingHistory::query()
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '<>', 'rp_evaluation_dataset'))
            ->each(fn ($history) => app(\App\Services\DigitalDocumentService::class)->sync($history));
    }

    public function down(): void
    {
        Schema::table('document_submissions', fn (Blueprint $table) => $table->dropColumn('answers'));
        Schema::table('training_programs', fn (Blueprint $table) => $table->dropColumn('digital_documents'));
    }
};
