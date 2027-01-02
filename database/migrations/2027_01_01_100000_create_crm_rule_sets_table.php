<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Backoffice › Sales › Rules & logic: every save is a new version (the page's change log).
 * Not read by the CRM workflow yet; the live rules are still the classes in App\Services\Crm\Rules.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_rule_sets')) {
            Schema::create('crm_rule_sets', function (Blueprint $table) {
                $table->id();
                $table->json('rules');
                $table->json('changes')->nullable();    // short lines for the change log
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_rule_sets');
    }
};
