<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_warning_supersessions', function (Blueprint $table): void {
            $table->string('old_category', 24)->nullable();
            $table->string('old_subcategory', 100)->nullable();
            $table->string('new_category', 24)->nullable();
            $table->string('new_subcategory', 100)->nullable();
            $table->foreignId('old_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('new_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->json('old_expected_department_ids')->nullable();
            $table->json('new_expected_department_ids')->nullable();
            $table->json('old_mappings')->nullable();
            $table->json('new_mappings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_warning_supersessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('old_department_id');
            $table->dropConstrainedForeignId('new_department_id');
            $table->dropColumn(['old_category', 'old_subcategory', 'new_category', 'new_subcategory', 'old_expected_department_ids', 'new_expected_department_ids', 'old_mappings', 'new_mappings']);
        });
    }
};
