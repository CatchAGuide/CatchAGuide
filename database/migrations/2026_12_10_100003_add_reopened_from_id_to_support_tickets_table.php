<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reopening a closed support ticket starts a new ticket with its own number; this points the new
 * ticket back at the closed one (Trello #1011).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('support_tickets', 'reopened_from_id')) {
            return;
        }

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreignId('reopened_from_id')->nullable()->after('user_id')
                ->constrained('support_tickets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('support_tickets', 'reopened_from_id')) {
            return;
        }

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopened_from_id');
        });
    }
};
