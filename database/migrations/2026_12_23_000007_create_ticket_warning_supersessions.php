<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_warning_supersessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warning_id')->constrained('ticket_routing_warnings')->restrictOnDelete();
            $table->foreignId('replacement_warning_id')->nullable()->constrained('ticket_routing_warnings')->restrictOnDelete();
            $table->string('reason');
            $table->string('operation', 40);
            $table->string('actor_type', 16);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('old_context');
            $table->json('new_context');
            $table->timestampTz('occurred_at');
            $table->unique('warning_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_warning_supersessions');
    }
};
