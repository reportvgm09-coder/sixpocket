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

];
