<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->string('subject', 200);
            $table->text('body');
            $table->string('priority', 16)->default('normal');
            $table->boolean('is_announcement')->default(false);
            $table->boolean('requires_acknowledgment')->default(false);
            $table->timestampsTz();
            $table->index(['sender_id', 'created_at']);
        });

        Schema::create('admin_message_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_message_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->unique(['admin_message_id', 'user_id']);
            $table->index(['user_id', 'read_at', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_message_recipients');
        Schema::dropIfExists('admin_messages');
    }
};
