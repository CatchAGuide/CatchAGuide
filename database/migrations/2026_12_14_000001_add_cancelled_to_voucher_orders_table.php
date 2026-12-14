<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guide Area › Vouchers: the guide can mark an order as "not completed"
 * (nicht zustande gekommen) instead of paid and sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('voucher_orders', 'is_cancelled')) {
                $table->boolean('is_cancelled')->default(false)->after('sent_at');
                $table->timestamp('cancelled_at')->nullable()->after('is_cancelled');
            }
        });
    }

    public function down(): void
    {
        Schema::table('voucher_orders', function (Blueprint $table) {
            foreach (['is_cancelled', 'cancelled_at'] as $column) {
                if (Schema::hasColumn('voucher_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
