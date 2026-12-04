<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trainees imported from the RP evaluation dataset only have a name, so
 * sex / province / city may be unknown ("Not specified") until an officer
 * completes the profile. A `source` tag marks imported trainees and their
 * imported attendance, so they can be told apart — or removed — as a set.
 *
 * Existing MySQL/MariaDB databases get the columns relaxed here; fresh
 * installs (and the SQLite test database) already create them nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE trainee_profiles
                MODIFY sex ENUM('Male','Female') NULL,
                MODIFY province VARCHAR(255) NULL,
                MODIFY city_municipality VARCHAR(255) NULL");
        }

        Schema::table('trainee_profiles', function (Blueprint $table) {
            $table->string('source', 40)->nullable()->after('is_historical');
        });
        Schema::table('training_history', function (Blueprint $table) {
            $table->string('source', 40)->nullable()->after('is_historical');
        });
    }

    public function down(): void
    {
        Schema::table('training_history', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('trainee_profiles', fn (Blueprint $table) => $table->dropColumn('source'));
    }
};
