<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TABLE staff_governance_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, target_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, type VARCHAR NOT NULL CHECK (type IN ('admin_promotion','super_admin_recommendation')), requester_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT, reason TEXT NOT NULL, status VARCHAR NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')), reviewer_id INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT, reviewed_at DATETIME NULL, review_explanation TEXT NULL, created_at DATETIME NULL, updated_at DATETIME NULL)");
            DB::statement('CREATE INDEX staff_governance_requests_status_type_index ON staff_governance_requests (status, type)');
            DB::statement('CREATE INDEX staff_governance_requests_target_user_id_index ON staff_governance_requests (target_user_id)');
            DB::statement('CREATE INDEX staff_governance_requests_requester_id_index ON staff_governance_requests (requester_id)');
            DB::statement('CREATE INDEX staff_governance_requests_reviewer_id_index ON staff_governance_requests (reviewer_id)');
        } else {
            Schema::create('staff_governance_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('target_user_id')->constrained('users')->restrictOnDelete();
                $table->string('type');
                $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
                $table->text('reason');
                $table->string('status')->default('pending');
                $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestampTz('reviewed_at')->nullable();
                $table->text('review_explanation')->nullable();
                $table->timestampsTz();
                $table->index(['status', 'type']);
                $table->index('target_user_id');
                $table->index('requester_id');
                $table->index('reviewer_id');
            });
        }
        Schema::create('staff_governance_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action')->index();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->text('reason')->nullable();
            $table->timestampsTz();
            $table->index(['target_user_id', 'created_at']);
            $table->index('actor_id');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE staff_governance_requests ADD CONSTRAINT staff_governance_request_values_check CHECK (type IN ('admin_promotion', 'super_admin_recommendation') AND status IN ('pending', 'approved', 'rejected'))");
        }
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX staff_governance_one_pending_type ON staff_governance_requests (target_user_id, type) WHERE status = 'pending'");
        }
    }
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE staff_governance_requests DROP CONSTRAINT staff_governance_request_values_check');
        }
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) DB::statement('DROP INDEX staff_governance_one_pending_type');
        Schema::dropIfExists('staff_governance_audits');
        Schema::dropIfExists('staff_governance_requests');
    }
};
