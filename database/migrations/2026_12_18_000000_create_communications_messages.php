<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('communications_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->json('sender_snapshot');
            $table->string('category', 16);
            $table->string('audience_type', 24);
            $table->json('audience_snapshot');
            $table->string('subject', 200);
            $table->longText('body');
            $table->boolean('requires_acknowledgment')->default(false);
            $table->timestampTz('published_at');
            $table->timestampTz('active_until');
            $table->timestampsTz();
            $table->index(['category', 'active_until', 'published_at']);
        });
        Schema::create('communication_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('communication_message_id')->constrained('communications_messages')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->json('recipient_snapshot');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampsTz();
            $table->unique(['communication_message_id','user_id']);
            $table->index(['user_id','read_at','communication_message_id']);
            $table->index(['user_id','acknowledged_at']);
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('communication_recipients');
        Schema::dropIfExists('communications_messages');
    }
};
