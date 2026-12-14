<?php

namespace App\Http\Requests\Auth;

use App\Models\Club;
use App\Models\User;
use App\Support\IndianMobile;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Wrong passwords allowed per number or email, per minute. */
    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 60;

    /** A bcrypt hash of a random password nobody knows (cost 12). */
    private const NOBODY_HASH = '$2y$12$Se9UlrQkq76RFiHWy3HsW.v7ZAS2MWwiS5NuKteZrfa6Wz6nXo64u';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Enter your mobile number or email.',
            'password.required' => 'Enter your password.',
        ];
    }

    /**
     * Checks the details and signs the user in, or throws a validation error.
     */
    public function authenticate(): User
    {
        $this->ensureNotLocked();

        $user = $this->findUser();

        // Check a password even when nobody matched, so the reply takes
        // the same time and doesn't reveal which numbers have accounts.
        $passwordMatches = Hash::check(
            $this->string('password'),
            $user?->password ?? self::NOBODY_HASH,
        );

        if (! $user || ! $passwordMatches) {
            RateLimiter::hit($this->throttleKey(), self::LOCK_SECONDS);

            throw ValidationException::withMessages([
                'login' => 'That mobile number or email and password don’t match.',
            ]);
        }

        if (! $user->active) {
            throw ValidationException::withMessages([
                'login' => 'This login has been switched off. Ask the owner to turn it back on.',
            ]);
        }

        if (! $user->roleIn(Club::current())) {
            throw ValidationException::withMessages([
                'login' => 'This login doesn’t have access to this club. Ask the owner.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Auth::getProvider()->rehashPasswordIfRequired($user, ['password' => $this->string('password')]);
        Auth::login($user, $this->boolean('remember'));

        return $user;
    }

    private function findUser(): ?User
    {
        $login = $this->identifier();

        if ($login === null) {
            return null;
        }

        return str_contains($login, '@')
            ? User::where('email', $login)->first()
            : User::where('phone', $login)->first();
    }

    /**
     * The login as stored: a lower-case email, or +91 and 10 digits.
     */
    private function identifier(): ?string
    {
        $typed = trim($this->string('login'));

        return str_contains($typed, '@') ? mb_strtolower($typed) : IndianMobile::normalize($typed);
    }

    private function ensureNotLocked(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => "Too many wrong tries. Wait {$seconds} seconds, then try again.",
        ]);
    }

    private function throttleKey(): string
    {
        $login = $this->identifier() ?? mb_strtolower(trim($this->string('login')));

        return 'login:'.$login.'|'.$this->ip();
    }
}
