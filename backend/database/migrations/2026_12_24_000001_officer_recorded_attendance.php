<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance the Project Officer records by hand (for a participant who cannot
 * scan the QR): who recorded the session, and whether its time in came from a
 * QR scan or from the officer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->string('time_in_source', 20)->default('qr')->after('time_in'); // qr | officer
            $table->foreignId('recorded_by')->nullable()->after('time_out_source')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn('time_in_source');
        });
    }
};
