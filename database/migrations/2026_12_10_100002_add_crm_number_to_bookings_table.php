<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking number from the CRM process (Trello #1000). The CRM isn't built yet: it fills this
 * column when it is. Until then Booking::displayNumber() falls back to "#id".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('bookings', 'crm_number')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('crm_number', 32)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('bookings', 'crm_number')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['crm_number']);
            $table->dropColumn('crm_number');
        });
    }
};
