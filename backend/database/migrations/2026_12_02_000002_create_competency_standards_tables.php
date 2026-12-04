<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Competency standards (the "competency standards in the system" of the
 * Competency Gap Analysis definition): every commodity ATI-RTC XIII trains
 * on, the training courses that make up its value chain — each at exactly
 * one chain level, flagged required or optional — and which course each
 * training program (batch) delivers. A chain level is "required" for a
 * commodity when it has at least one required course (Table 5's Required
 * Training column), so not every commodity needs all five levels.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commodities', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('training_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commodity_id')->constrained('commodities')->cascadeOnDelete();
            $table->string('name');
            $table->string('chain_level', 20);
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['commodity_id', 'name']);
            $table->index(['commodity_id', 'chain_level']);
        });

        Schema::table('training_programs', function (Blueprint $table) {
            $table->foreignId('training_course_id')->nullable()->after('chain_levels')
                ->constrained('training_courses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('training_course_id');
        });
        Schema::dropIfExists('training_courses');
        Schema::dropIfExists('commodities');
    }
};
