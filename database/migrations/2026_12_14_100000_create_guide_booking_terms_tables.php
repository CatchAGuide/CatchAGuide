<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guide booking terms (Trello #1024): the guide's own payment and cancellation terms, and the
 * snapshot of the effective terms on each booking when the guide confirms it. Guides without a
 * row use the Catch A Guide standard from config/booking_terms.php. Payment methods stay on users
 * (bar_allowed, banktransfer_*, paypal_*): only their form moved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('guide_booking_terms')) {
            Schema::create('guide_booking_terms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('payment_terms_mode', 20)->default('cag_standard');
                // Own values, kept while the mode is back on the standard.
                $table->unsignedTinyInteger('deposit_percent')->nullable();
                $table->unsignedTinyInteger('deposit_due_days_after_confirmation')->nullable();
                $table->unsignedTinyInteger('balance_due_days_before_tour')->nullable();
                $table->string('cancellation_terms_mode', 20)->default('cag_standard');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('guide_cancellation_tiers')) {
            Schema::create('guide_cancellation_tiers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('position');
                // NULL on the last step ("X days or less before the tour, or no-show").
                $table->unsignedSmallInteger('more_than_days_before')->nullable();
                $table->unsignedTinyInteger('retain_percent');
                $table->timestamps();

                $table->unique(['user_id', 'position']);
            });
        }

        if (! Schema::hasColumn('bookings', 'booking_terms')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->json('booking_terms')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bookings', 'booking_terms')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('booking_terms');
            });
        }

        Schema::dropIfExists('guide_cancellation_tiers');
        Schema::dropIfExists('guide_booking_terms');
    }
};
