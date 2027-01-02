<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guide Area › Calendar: a tour the guide opened on one date that its season/weekday rules or a
 * manual block would otherwise close (feedback Dec 2026). One date only; the tour's settings
 * stay as they are. Own table rather than a calendar_schedule type: that column is a DB enum and
 * calendar_schedule rows are blocks, read as such by the iCal export.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tour_date_openings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('guiding_id');
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->timestamps();

            $table->unique(['guiding_id', 'date']);
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_date_openings');
    }
};
