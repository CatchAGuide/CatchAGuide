<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking number (Trello #1000). It comes from the CRM process, which isn't built yet: the CRM
 * fills this column when it is. Until then Booking::displayNumber() falls back to "#id".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('bookings', 'booking_number')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('booking_number', 32)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('bookings', 'booking_number')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['booking_number']);
            $table->dropColumn('booking_number');
        });
    }
};
