<?php

/*
 * The new admin at /backoffice, built from the CRM mockup (artifact 5orTRSYxU8xHyMKSd4jTas).
 * It shows every page of the old /admin in its own shell and holds the Sales CRM (CRM_ENABLED).
 * The old /admin stays as it is. Off by default, so production is unchanged until it is turned on.
 */
return [

    'enabled' => (bool) env('BACKOFFICE_ENABLED', false),

];
