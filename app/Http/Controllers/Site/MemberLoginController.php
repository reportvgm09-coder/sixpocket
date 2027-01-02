<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Members\CurrentMember;
use App\Members\LoginRefused;
use App\Members\SignInMember;
use App\Models\Club;
use App\Support\IndianMobile;
use App\Support\Mode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class MemberLoginController extends Controller
{
    /** The website's front door. Members go straight to the tables. */
    public function start(Request $request): View|RedirectResponse
    {
        if (Mode::isHub()) {
            return redirect('/counter');
        }

        // Links to a table from before the tables moved to /book still open it.
        if (CurrentMember::get($request) || $request->has('book')) {
            return redirect()->route('home', $request->only('book'));
        }

        return $this->page(start: true);
    }

    public function create(Request $request): View|RedirectResponse
    {
        return CurrentMember::get($request)
            ? redirect()->route('member.account')
            : $this->page();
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

        return redirect()->route('start')->withoutCookie(CurrentMember::COOKIE);
    }

    private function page(bool $start = false): View
    {
        return view('site.member.login', ['club' => Club::current(), 'start' => $start]);
    }

    private function back(string $field, string $message): RedirectResponse
    {
        return redirect()->route('member.login')->withErrors([$field => $message])->withInput(request()->only('phone'));
    }
}
