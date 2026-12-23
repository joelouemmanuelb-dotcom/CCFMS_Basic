<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_department_responsibilities', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 24);
            $table->string('subcategory', 100)->nullable();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['category', 'subcategory', 'department_id']);
            $table->index(['category', 'subcategory', 'is_active']);
        });
        Schema::create('ticket_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->string('ticket_reference', 40);
            $table->foreignId('from_department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('to_department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('transferred_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('result', 24)->default('completed');
            $table->timestampTz('transferred_at');
            $table->timestampsTz();
            $table->index(['from_department_id', 'transferred_at']);
            $table->index(['to_department_id', 'transferred_at']);
        });
        Schema::create('ticket_routing_warnings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('outcome', 24);
            $table->text('explanation');
            $table->string('state', 24)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('review_reason')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['department_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_routing_warnings');
        Schema::dropIfExists('ticket_transfers');
        Schema::dropIfExists('ticket_department_responsibilities');
    }
};
