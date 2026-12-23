<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->timestampTz('done_confirmed_at')->nullable();
            $table->timestampTz('customer_access_expires_at')->nullable();
            $table->timestampTz('archived_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn(['done_confirmed_at', 'customer_access_expires_at', 'archived_at']);
        });
    }
};
