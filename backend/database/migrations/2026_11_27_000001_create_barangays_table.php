<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official barangay list per city/municipality (PSGC), so address entry can
 * be a dropdown instead of free text — consistent spelling for reports and
 * demographic breakdowns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barangays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->string('name');
            $table->string('psgc_code', 12)->unique();
            $table->timestamps();

            $table->index(['location_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangays');
    }
};
