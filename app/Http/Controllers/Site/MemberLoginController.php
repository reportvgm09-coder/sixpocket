<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Members\CurrentMember;
use App\Members\LoginRefused;
use App\Members\SignInMember;
use App\Models\Club;
use App\Support\IndianMobile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class MemberLoginController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        return CurrentMember::get($request)
            ? redirect()->route('member.account')
            : view('site.member.login', ['club' => Club::current()]);
    }

    public function store(Request $request, SignInMember $signIn): RedirectResponse
    {
        $typed = $request->input('phone');
        $phone = is_string($typed) ? IndianMobile::normalize($typed) : null;
        if ($phone === null) {
            return $this->back('phone', 'Enter a 10-digit mobile number.');
        }

        $code = $request->input('code');
        try {
            $token = $signIn->handle(Club::current(), $phone, is_string($code) ? $code : '', (string) $request->ip());
        } catch (LoginRefused $e) {
            return $this->back('code', $e->getMessage());
        }

        $request->session()->regenerate();

        return redirect()->route('member.account')->withCookie(Cookie::make(
            CurrentMember::COOKIE, $token, config('sixpocket.members.signed_in_days') * 24 * 60,
            secure: config('session.secure') ?? $request->isSecure(), httpOnly: true, sameSite: 'lax',
        ));
    }

    public function destroy(Request $request): RedirectResponse
    {
        CurrentMember::signOut($request);

        return redirect()->route('home')->withoutCookie(CurrentMember::COOKIE);
    }

    private function back(string $field, string $message): RedirectResponse
    {
        return redirect()->route('member.login')->withErrors([$field => $message])->withInput(request()->only('phone'));
    }
}
