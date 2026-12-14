<?php

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

beforeEach(function () {
    config(['sixpocket.club' => 'six-pocket']);
});

function askOwnerDetails(array $answers): PendingCommand
{
    $answers = [
        'Name' => 'Ravi Kumar',
        'Email' => 'Owner@SixPocket.in',
        'Mobile number (optional)' => '98765 43210',
        'Password' => 'a-long-password',
        'Type the password again' => 'a-long-password',
        ...$answers,
    ];

    $command = test()->artisan('sixpocket:create-owner');
    foreach ($answers as $question => $answer) {
        $command->expectsQuestion($question, $answer);
    }

    return $command;
}

it('creates the club and an owner login for it', function () {
    askOwnerDetails([])->assertSuccessful();

    $owner = User::where('email', 'owner@sixpocket.in')->firstOrFail();
    $club = Club::where('slug', 'six-pocket')->firstOrFail();

    expect($owner->name)->toBe('Ravi Kumar')
        ->and($owner->phone)->toBe('+919876543210')
        ->and(Hash::check('a-long-password', $owner->password))->toBeTrue()
        ->and($owner->roleIn($club))->toBe(Role::Owner)
        ->and($club->name)->toBe('The Six Pocket');
});

it('uses the club when it already exists', function () {
    $club = Club::create(['name' => 'Six Pocket Andheri', 'slug' => 'six-pocket']);

    askOwnerDetails([])->assertSuccessful();

    expect(Club::count())->toBe(1)
        ->and(User::where('email', 'owner@sixpocket.in')->first()->roleIn($club))->toBe(Role::Owner);
});

it('leaves the mobile number empty when none is given', function () {
    askOwnerDetails(['Mobile number (optional)' => ''])->assertSuccessful();

    expect(User::where('email', 'owner@sixpocket.in')->first()->phone)->toBeNull();
});

it('refuses details it cannot use and creates nothing', function (array $answers) {
    askOwnerDetails($answers)->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'not an email' => [['Email' => 'owner-at-sixpocket']],
    'not a mobile number' => [['Mobile number (optional)' => '12345']],
    'password too short' => [['Password' => 'short', 'Type the password again' => 'short']],
    'passwords differ' => [['Type the password again' => 'another-password']],
]);

it('refuses an email or number that already has a login', function (array $existing) {
    User::factory()->create($existing);

    askOwnerDetails([])->assertFailed();

    expect(User::count())->toBe(1);
})->with([
    'same email' => [['email' => 'owner@sixpocket.in']],
    'same number' => [['phone' => '+919876543210']],
]);
