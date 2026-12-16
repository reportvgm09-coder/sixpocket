<?php

return [

    /*
    | The slug of the club this site serves. Each club's staff, stations
    | and bills belong to a club row; at launch there is one club.
    */
    'club' => env('SIXPOCKET_CLUB', 'six-pocket'),

    /*
    | Where this copy runs. "cloud" is the website on Hostinger; "hub" is the
    | counter app on the club PC, which syncs with the website.
    */
    'mode' => env('SIXPOCKET_MODE', 'cloud'),

    /*
    | The club PC and the website (local hub design). Times are in seconds
    | unless the name says otherwise.
    */
    'hub' => [
        'website' => env('SIXPOCKET_WEBSITE', 'https://www.sixpocket.in'),
        'min_pc_version' => env('SIXPOCKET_MIN_PC_VERSION', '1.0.0'),
        'app_version' => env('NATIVEPHP_APP_VERSION', '1.0.0'), // this copy's version, on the PC
        'sync_seconds' => 5,             // the PC syncs this often
        'offline_after_seconds' => 15,   // the counter shows "No internet" after this
        'pause_after_seconds' => 60,     // the website pauses today after this
        'clock_warning_seconds' => 120,  // the counter warns when the PC clock is further off
        'full_refresh_minutes' => 10,    // the PC re-downloads what it keeps
        'keep_days' => 90,               // floor records the PC keeps
        'pairing_code_minutes' => 15,    // a pairing code is valid this long
        'answer_timeout_seconds' => 5,   // a phone booking waits this long for the website
        'batch' => 100,                  // outbox entries per sync request
        'pull_overlap' => 50,            // change-log entries fetched again each pull
        'user_data_path' => env('NATIVEPHP_USER_DATA_PATH'), // the desktop app's own folder on the PC
    ],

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
