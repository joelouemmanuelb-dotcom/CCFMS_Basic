<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_relations_permission_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('scope', 48);
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->text('grant_reason');
            $table->timestampTz('granted_at');
            $table->string('status', 16)->default('active');
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'department_id', 'scope', 'status']);
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX customer_relations_permission_active_unique ON customer_relations_permission_grants (user_id, department_id, scope) WHERE status = 'active'");
        }
    }

    public function down(): void { Schema::dropIfExists('customer_relations_permission_grants'); }
};
