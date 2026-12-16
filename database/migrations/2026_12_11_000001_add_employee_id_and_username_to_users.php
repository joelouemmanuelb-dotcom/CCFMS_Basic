<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateEmails = DB::table('users')
            ->selectRaw('LOWER(email)')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateEmails) {
            throw new RuntimeException('Cannot add case-insensitive staff identifiers until duplicate email addresses are resolved. No user rows were modified.');
        }

        Schema::table('users', function (Blueprint $table) {
            // Nullable only for legacy rows; new accounts require both fields in the User model.
            $table->string('employee_id')->nullable();
            $table->string('username')->nullable();
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX users_employee_id_lower_unique ON users (LOWER(employee_id))');
            DB::statement('CREATE UNIQUE INDEX users_username_lower_unique ON users (LOWER(username))');
            DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (LOWER(email))');
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('employee_id');
                $table->unique('username');
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX users_employee_id_lower_unique');
            DB::statement('DROP INDEX users_username_lower_unique');
            DB::statement('DROP INDEX users_email_lower_unique');
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['employee_id']);
                $table->dropUnique(['username']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['employee_id', 'username']);
        });
    }
};
