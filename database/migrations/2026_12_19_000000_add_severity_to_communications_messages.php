<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::table('communications_messages', function (Blueprint $table): void { $table->string('severity',16)->nullable()->after('category'); }); }
    public function down(): void { Schema::table('communications_messages', function (Blueprint $table): void { $table->dropColumn('severity'); }); }
};
