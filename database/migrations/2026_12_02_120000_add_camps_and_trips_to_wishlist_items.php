<?php

use App\Models\Camp;
use App\Models\Trip;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Favourites for camps and trips too: a row saves exactly one of guiding_id, camp_id, trip_id.
 * guiding_id becomes nullable; existing rows (tours) are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wishlist_items', function (Blueprint $table) {
            $table->unsignedBigInteger('guiding_id')->nullable()->change();
            $table->foreignIdFor(Camp::class)->nullable()->after('guiding_id')->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Trip::class)->nullable()->after('camp_id')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'camp_id']);
            $table->unique(['user_id', 'trip_id']);
        });
    }

    public function down(): void
    {
        Schema::table('wishlist_items', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'camp_id']);
            $table->dropUnique(['user_id', 'trip_id']);
            $table->dropConstrainedForeignIdFor(Camp::class);
            $table->dropConstrainedForeignIdFor(Trip::class);
        });
        // Leaves guiding_id nullable: rows of camps/trips are gone, but making it NOT NULL again
        // would fail if any null rows were left behind.
    }
};
