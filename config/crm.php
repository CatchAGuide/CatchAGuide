<?php

/*
 * Sales CRM (Admin › Sales). Spec: Jonas's "CRM implementation project plan" v2 and docs/crm/.
 */
return [

    // Turns the CRM pages and menu on. Off by default; the CRM goes live as a whole (D43).
    'enabled' => (bool) env('CRM_ENABLED', false),

    // Legacy record adapters (App\Contracts\Crm\CaseSourceAdapter), one per source table.
    // Each product phase (3–7) adds its adapter here.
    'sources' => [
        App\Services\Crm\Sources\BookingCaseSource::class,       // Phase 3: tours
        App\Services\Crm\Sources\CampRequestCaseSource::class,   // Phase 4: camps
        App\Services\Crm\Sources\TripRequestCaseSource::class,   // Phase 5: trips
        App\Services\Crm\Sources\VoucherCaseSource::class,       // Phase 6: vouchers
        App\Services\Crm\Sources\ContactCaseSource::class,       // Phase 7: contact messages
    ],

    // Rules per product (App\Contracts\Crm\CaseRules). Products not listed use the shared rules.
    'rules' => [
        'tour' => App\Services\Crm\Rules\TourCaseRules::class,
        'camp' => App\Services\Crm\Rules\VacationRequestCaseRules::class,
        'trip' => App\Services\Crm\Rules\VacationRequestCaseRules::class,
        'voucher' => App\Services\Crm\Rules\VoucherCaseRules::class,
        'contact' => App\Services\Crm\Rules\ContactCaseRules::class,
    ],

    // Reply-to of every email written in a case (D19).
    'reply_to' => env('CRM_REPLY_TO', 'booking@catchaguide.com'),

    // Safety cap for the To do today list.
    'today_limit' => 500,

];
