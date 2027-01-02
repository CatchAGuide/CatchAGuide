<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Proof that the customer agreed to the terms (AGB) when booking or requesting (D41).
// One row per booking, camp or trip request, voucher order or request, contact message.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('terms_consents')) {
            Schema::create('terms_consents', function (Blueprint $table) {
                $table->id();
                $table->string('consentable_type');               // model class, as in finance_items
                $table->unsignedBigInteger('consentable_id');
                $table->string('method', 20);                     // checkbox, submit_notice
                $table->string('terms_version', 40)->nullable();  // version or date of the AGB shown
                $table->string('language', 5)->nullable();
                $table->timestamp('accepted_at');
                $table->unique(['consentable_type', 'consentable_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('terms_consents');
    }
};
