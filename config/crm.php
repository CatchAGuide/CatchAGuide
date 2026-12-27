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
    ],

    // Rules per product (App\Contracts\Crm\CaseRules). Products not listed use the shared rules.
    'rules' => [
    ],

    // Safety cap for the To do today list.
    'today_limit' => 500,

];
