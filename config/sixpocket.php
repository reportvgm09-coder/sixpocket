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
        'app_version' => env('NATIVEPHP_APP_VERSION', '1.1.0'), // this copy's version, on the PC
        'sync_seconds' => 5,             // the PC syncs this often
        'fast_seconds' => 1,             // and this often while the website's Tables page is open
        'watch_seconds' => 15,           // the page counts as open this long after it last refreshed
        'request_seconds' => 30,         // the PC must take a website request within this
        'website_tables_version' => '1.1.0', // the first PC app the website can ask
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
    | Members signing in on the website with a code sent by SMS.
    */
    'members' => [
        'code_minutes' => 5,
        'code_tries' => 5,
        'resend_seconds' => 30,
        'codes_per_number' => 3,       // an hour
        'codes_per_connection' => 10,  // an hour
        'codes_per_day' => 200,        // sent, on the whole site
        'signed_in_days' => 90,
    ],

    /*
    | Lights and TVs, switched by relay boards from the club PC.
    */
    'lights' => [
        'check_seconds' => 10,       // each board is asked for its relays this often
        'retry_seconds' => 10,       // a silent board is tried again after this
        'connect_seconds' => 1,
        'answer_seconds' => 3,
        'warn_after_seconds' => 20,  // the counter warns after this long without an answer
        'hand_minutes' => 15,        // a light put on by hand stays on this long
        'test_seconds' => 3,
    ],

    /*
    | The booking rules the owner can't change (design, section 5.5). The
    | rest, and the minimum charge, are on the club (owner pages, Booking
    | rules). Times are in minutes.
    */
    'booking' => [
        'step_minutes' => 30,          // start times every half hour
        'soon_minutes' => 60,          // the map's "Booked at" state
        'counter_due_minutes' => 30,   // the counter's Booked state
    ],

];
