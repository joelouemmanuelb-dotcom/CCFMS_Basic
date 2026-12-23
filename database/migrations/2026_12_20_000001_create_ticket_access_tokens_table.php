<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index(['ticket_id', 'expires_at'], 'ticket_access_tokens_ticket_expiry_index');
            $table->index('issued_by_user_id', 'ticket_access_tokens_issuer_index');
        });

        DB::statement('CREATE UNIQUE INDEX ticket_access_tokens_one_unrevoked_per_ticket ON ticket_access_tokens (ticket_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_access_tokens');
    }
};
