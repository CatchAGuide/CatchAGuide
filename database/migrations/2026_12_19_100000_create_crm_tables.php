<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_cases')) {
            Schema::create('crm_cases', function (Blueprint $table) {
                $table->id();
                $table->string('case_number', 20)->unique();      // CAG-YYMM-XXXX (D3)
                $table->string('product_type', 20)->index();      // tour, camp, trip, voucher, contact
                $table->string('process_type', 20)->default('standard');
                // Link to the legacy record. Set when the case is created from it, or once,
                // later, when a hand-made case gets its record (first offer or voucher order).
                $table->string('source_type', 30)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('status', 20)->default('new')->index();
                $table->timestamp('status_changed_at')->useCurrent();
                $table->text('lost_reason')->nullable();          // D14
                $table->foreignId('linked_case_id')->nullable()->constrained('crm_cases')->nullOnDelete();
                $table->foreignId('owner_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->date('follow_up_date')->nullable()->index();
                $table->unsignedTinyInteger('reminder_count')->default(0);
                $table->timestamp('opened_at')->nullable();
                $table->string('channel', 20)->default('website');
                $table->string('customer_name')->nullable();
                $table->string('customer_email')->nullable()->index();
                $table->string('customer_phone')->nullable();
                $table->string('language', 5)->nullable();
                $table->string('listing_type', 20)->nullable();   // tour, camp, trip
                $table->unsignedBigInteger('listing_id')->nullable();
                $table->date('travel_from')->nullable();
                $table->date('travel_to')->nullable()->index();
                $table->unsignedSmallInteger('guests')->nullable();
                $table->json('request_details')->nullable();      // hand-made cases only
                $table->foreignId('created_by_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->timestamps();
                $table->unique(['source_type', 'source_id']);
            });
        }

        if (! Schema::hasTable('crm_activities')) {
            Schema::create('crm_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('case_id')->constrained('crm_cases')->cascadeOnDelete();
                // note, call, status, task_done, follow_up, owner, link
                $table->string('type', 20);
                $table->string('task_key', 50)->nullable();
                $table->text('body')->nullable();
                $table->json('meta')->nullable();                 // old and new value
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activities');
        Schema::dropIfExists('crm_cases');
    }
};
