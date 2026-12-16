<?php

use App\Enums\StaffRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement("ALTER TABLE users ADD COLUMN role VARCHAR NOT NULL DEFAULT 'cr' CHECK (role IN ('super_admin','admin','cr','department_staff'))");
            DB::statement("ALTER TABLE users ADD COLUMN department_id INTEGER NULL REFERENCES departments(id) ON DELETE RESTRICT");
            DB::statement('ALTER TABLE users ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT 1');
            DB::statement('CREATE INDEX users_role_index ON users (role)');
            DB::statement('CREATE INDEX users_department_id_index ON users (department_id)');
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->default(StaffRole::Cr->value)->index();
                $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
                $table->index('department_id');
                $table->boolean('is_active')->default(true);
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_department_check CHECK (role IN ('super_admin', 'admin', 'cr', 'department_staff'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_department_check');
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX users_role_index');
            DB::statement('DROP INDEX users_department_id_index');
            DB::statement('ALTER TABLE users DROP COLUMN department_id');
            DB::statement('ALTER TABLE users DROP COLUMN is_active');
            DB::statement('ALTER TABLE users DROP COLUMN role');
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('department_id');
                $table->dropColumn(['role', 'is_active']);
            });
        }

        Schema::dropIfExists('departments');
    }
};
