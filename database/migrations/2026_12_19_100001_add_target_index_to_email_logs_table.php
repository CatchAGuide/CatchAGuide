<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('email_logs', ['target'])) {
            Schema::table('email_logs', fn (Blueprint $table) => $table->index('target'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('email_logs', ['target'])) {
            Schema::table('email_logs', fn (Blueprint $table) => $table->dropIndex(['target']));
        }
    }
};
