<?php

/*
 * Guide booking terms (Trello #1024, "Booking Terms Implementation Plan" v1.0, 14 Dec 2026).
 *
 * The Catch A Guide standard lives here, once, not per guide: a guide on the standard always gets
 * the current values, so changing the standard here reaches every guide who uses it. Bookings
 * keep the snapshot taken when the guide confirmed them (bookings.booking_terms).
 */
return [
    'standard' => [
        'deposit_percent' => 30,
        'deposit_due_days_after_confirmation' => 7,
        // 0 = on the day of the tour.
        'balance_due_days_before_tour' => 0,
        // Ordered from the earliest step; the last step (more_than_days_before null) covers late
        // cancellations and no-shows. retain_percent = share of the amount already paid.
        'cancellation_tiers' => [
            ['more_than_days_before' => 7, 'retain_percent' => 0],
            ['more_than_days_before' => null, 'retain_percent' => 100],
        ],
    ],

    // Dropdown values on the "My own terms" side (spec 3.2 and 5.3).
    'options' => [
        'deposit_percent' => [10, 20, 30, 40, 50, 60, 70, 80, 90, 100],
        'deposit_due_days_after_confirmation' => [3, 7, 14],
        'balance_due_days_before_tour' => [0, 7, 14, 30],
        'retain_percent' => [0, 10, 20, 30, 40, 50, 60, 70, 80, 90, 100],
    ],

    // Cancellation steps, the last step included (spec 5.3).
    'tiers_min' => 2,
    'tiers_max' => 4,
    'max_days_before' => 365,

    // "NEW" badge next to the sidebar item until this date (spec 2, P2). Empty = no badge.
    'nav_new_until' => env('BOOKING_TERMS_NEW_UNTIL', '2027-02-15'),
];
