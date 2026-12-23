<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_transfers', function (Blueprint $table): void {
            $table->foreignId('assigned_staff_id')->nullable()->after('transferred_by_user_id')->constrained('users')->restrictOnDelete();
        });
        Schema::table('ticket_routing_warnings', function (Blueprint $table): void {
            $table->json('expected_department_ids')->nullable();
            $table->string('decision', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_routing_warnings', function (Blueprint $table): void {
            $table->dropColumn(['expected_department_ids', 'decision']);
        });
        Schema::table('ticket_transfers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_staff_id');
        });
    }
};
