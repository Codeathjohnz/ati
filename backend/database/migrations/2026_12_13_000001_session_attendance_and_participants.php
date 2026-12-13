<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panel feedback:
 *  - attendance per session (morning / afternoon), with time in and time out,
 *    so hours, absences and "attendance required" can be measured;
 *  - a participant limit per training and the officer's selection of who is in;
 *  - Resource Person accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_history_id')->constrained('training_history')->cascadeOnDelete();
            $table->foreignId('trainee_id')->constrained('trainee_profiles')->cascadeOnDelete();
            $table->foreignId('training_program_id')->constrained('training_programs')->cascadeOnDelete();
            $table->date('session_date');
            $table->string('period', 2); // am | pm
            $table->dateTime('time_in');
            $table->dateTime('time_out')->nullable();
            $table->string('time_out_source', 20)->nullable(); // qr | officer
            $table->timestamps();

            $table->unique(['training_history_id', 'session_date', 'period']);
            $table->index(['training_program_id', 'session_date', 'period']);
        });

        Schema::table('training_programs', function (Blueprint $table) {
            $table->unsignedInteger('max_participants')->nullable()->after('venue');
            $table->decimal('hours_per_session', 4, 2)->default(4)->after('max_participants');
            $table->decimal('required_hours', 6, 2)->nullable()->after('hours_per_session');
        });

        Schema::table('training_registrations', function (Blueprint $table) {
            $table->string('status', 20)->default('selected')->after('registered_at'); // selected | waitlisted
            $table->foreignId('added_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','project_officer','trainee','resource_person') NOT NULL DEFAULT 'trainee'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('users')->where('role', 'resource_person')->update(['role' => 'trainee', 'is_active' => false]);
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','project_officer','trainee') NOT NULL DEFAULT 'trainee'");
        }
        Schema::table('training_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn('status');
        });
        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropColumn(['max_participants', 'hours_per_session', 'required_hours']);
        });
        Schema::dropIfExists('attendance_logs');
    }
};
