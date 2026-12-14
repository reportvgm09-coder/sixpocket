<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use App\Support\IndianMobile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateOwner extends Command
{
    protected $signature = 'sixpocket:create-owner';

    protected $description = 'Create the owner login for this club (and the club, on first setup)';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Name'));
        $email = mb_strtolower(trim((string) $this->ask('Email')));
        $typedPhone = trim((string) $this->ask('Mobile number (optional)'));
        $password = (string) $this->secret('Password');
        $again = (string) $this->secret('Type the password again');

        $phone = $typedPhone === '' ? null : IndianMobile::normalize($typedPhone);

        $validator = Validator::make(
            compact('name', 'email', 'password', 'phone') + ['password_confirmation' => $again, 'typed_phone' => $typedPhone],
            [
                'name' => ['required', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'typed_phone' => [fn ($attribute, $value, $fail) => $value !== '' && $phone === null
                    ? $fail('That isn’t an Indian mobile number.') : null],
                'phone' => ['nullable', Rule::unique('users', 'phone')],
                'password' => ['required', 'min:8', 'confirmed'],
            ],
            [
                'email.unique' => 'That email already has a login.',
                'phone.unique' => 'That mobile number already has a login.',
                'password.confirmed' => 'The two passwords don’t match.',
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $phone, $password) {
            $club = Club::firstOrCreate(['slug' => config('sixpocket.club')], ['name' => 'The Six Pocket']);

            $owner = User::create(compact('name', 'email', 'phone', 'password'));
            $owner->clubs()->attach($club, ['role' => Role::Owner->value]);
        });

        $this->info("Owner login created for {$email}. Sign in at /login.");

        return self::SUCCESS;
    }
}
