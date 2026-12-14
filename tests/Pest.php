<?php

use App\Models\Club;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Creates a club and makes it the club this site serves.
 */
function currentClub(): Club
{
    $club = Club::factory()->create();
    config(['sixpocket.club' => $club->slug]);

    return $club;
}
