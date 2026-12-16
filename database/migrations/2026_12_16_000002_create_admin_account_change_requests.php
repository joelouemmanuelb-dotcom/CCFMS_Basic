<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('admin_account_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('category', 64)->default('identity_department');
            $table->json('before_values');
            $table->json('requested_values');
            $table->text('reason');
            $table->string('status', 16)->default('pending');
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_explanation')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index('requester_id');
            $table->index('target_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE admin_account_change_requests ADD CONSTRAINT admin_account_change_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'stale'))");
            DB::statement("ALTER TABLE admin_account_change_requests ADD CONSTRAINT admin_account_change_requests_category_check CHECK (category = 'identity_department')");
        }

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX admin_account_change_requests_one_pending_category ON admin_account_change_requests (target_user_id, category) WHERE status = 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE admin_account_change_requests DROP CONSTRAINT admin_account_change_requests_status_check');
            DB::statement('ALTER TABLE admin_account_change_requests DROP CONSTRAINT admin_account_change_requests_category_check');
        }

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX admin_account_change_requests_one_pending_category');
        }

        Schema::dropIfExists('admin_account_change_requests');
    }
};
