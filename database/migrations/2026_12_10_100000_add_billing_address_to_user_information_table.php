<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guide Area › Account & security: a billing address of its own (Trello #1004). By default the
 * billing address is the guide's address above it (billing_same_as_address = true); only when
 * the guide switches that off are the billing_* columns used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_information', function (Blueprint $table) {
            $table->boolean('billing_same_as_address')->default(true)->after('vat_not_registered');
            $table->string('billing_address', 150)->nullable()->after('billing_same_as_address');
            $table->string('billing_address_number', 20)->nullable()->after('billing_address');
            $table->string('billing_postal', 20)->nullable()->after('billing_address_number');
            $table->string('billing_city', 100)->nullable()->after('billing_postal');
            $table->string('billing_country', 2)->nullable()->after('billing_city');
        });
    }

    public function down(): void
    {
        Schema::table('user_information', function (Blueprint $table) {
            $table->dropColumn(['billing_same_as_address', 'billing_address', 'billing_address_number', 'billing_postal', 'billing_city', 'billing_country']);
        });
    }
};
