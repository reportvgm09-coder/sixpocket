<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']], [
            'email.required' => 'Enter the email on your login.',
            'email.email' => 'That doesn’t look like an email address.',
        ]);

        Password::sendResetLink(['email' => mb_strtolower(trim($request->string('email')))]);

        // The same reply whether or not the email has a login, so this
        // form can't be used to find out who has an account.
        return back()->with('status', 'If that email has a login, a link to set a new password is on its way. It works for 60 minutes.');
    }
}
