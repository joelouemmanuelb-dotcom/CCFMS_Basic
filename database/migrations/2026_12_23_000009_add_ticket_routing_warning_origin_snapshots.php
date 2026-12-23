<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_routing_warnings', function (Blueprint $table): void {
            $table->string('origin_category', 24)->nullable();
            $table->string('origin_subcategory', 100)->nullable();
            $table->foreignId('origin_assigned_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->json('origin_expected_department_ids')->nullable();
            $table->json('origin_mapping_snapshots')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_routing_warnings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('origin_assigned_department_id');
            $table->dropColumn(['origin_category', 'origin_subcategory', 'origin_expected_department_ids', 'origin_mapping_snapshots']);
        });
    }
};
