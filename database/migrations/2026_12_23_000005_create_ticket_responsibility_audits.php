<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_responsibility_audits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('responsibility_id');
            $table->string('operation', 24);
            $table->json('previous_values')->nullable();
            $table->json('new_values')->nullable();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->index(['responsibility_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_responsibility_audits');
    }
};
