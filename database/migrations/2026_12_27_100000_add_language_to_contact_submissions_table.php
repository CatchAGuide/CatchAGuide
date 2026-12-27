<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact messages keep the site language they were sent in, so the contact case and the product
 * case handed over from it know which language to answer in (CRM Phase 7).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contact_submissions', 'language')) {
            Schema::table('contact_submissions', function (Blueprint $table) {
                $table->string('language', 5)->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contact_submissions', 'language')) {
            Schema::table('contact_submissions', function (Blueprint $table) {
                $table->dropColumn('language');
            });
        }
    }
};
