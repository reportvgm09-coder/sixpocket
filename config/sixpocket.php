<?php

return [

    /*
    | The slug of the club this site serves. Each club's staff, stations
    | and bills belong to a club row; at launch there is one club.
    */
    'club' => env('SIXPOCKET_CLUB', 'six-pocket'),

    /*
    | The shortest session that is charged, in minutes. A shorter session
    | is charged for this long. Moves to the owner's settings later.
    */
    'billing_minimum_minutes' => (int) env('SIXPOCKET_BILLING_MINIMUM_MINUTES', 30),

    /*
    | Booking rules (design, section 5.5). They move to the owner's settings
    | page later; until then they are set here. Times are in minutes.
    */
    'booking' => [
        'window_days' => 3,            // today and the next two business days
        'staff_window_days' => 30,     // how far ahead staff can book a caller
        'step_minutes' => 30,          // start times every half hour
        'durations' => [60, 90, 120, 180],
        'min_minutes' => 60,           // the shortest booking
        'max_upcoming_per_phone' => 2, // online bookings one number can hold
        'grace_minutes' => 15,         // a table is held this long after the start
        'walkin_hold_minutes' => 60,   // an open-ended walk-in holds the next hour
        'soon_minutes' => 60,          // the map's "Booked at" state
        'counter_due_minutes' => 30,   // the counter's Booked state
    ],

];
