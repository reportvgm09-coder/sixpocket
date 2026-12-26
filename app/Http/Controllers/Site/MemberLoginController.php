<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Members\CheckLoginCode;
use App\Members\CurrentMember;
use App\Members\LoginRefused;
use App\Members\SendLoginCode;
use App\Models\Club;
use App\Models\LoginCode;
use App\Support\IndianMobile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class MemberLoginController extends Controller
{
    /** Which request for a code this browser made. */
    private const SESSION = 'member_code';

    public function create(Request $request, SendLoginCode $codes): View|RedirectResponse
    {
        return CurrentMember::get($request)
            ? redirect()->route('member.account')
            : view('site.member.login', ['club' => Club::current(), 'available' => $codes->available()]);
    }

    public function store(Request $request, SendLoginCode $codes): RedirectResponse
    {
        $typed = $request->input('phone');
        $phone = is_string($typed) ? IndianMobile::normalize($typed) : null;
        if ($phone === null) {
            return $this->back('Enter a 10-digit mobile number.');
        }

        try {
            $login = $codes->handle(Club::current(), $phone, (string) $request->ip());
        } catch (LoginRefused $e) {
            // Asking again too soon keeps them where they can type the code.
            $waiting = LoginCode::find($request->session()->get(self::SESSION))?->phone === $phone;

            return $this->back($e->getMessage(), $waiting && $codes->available() ? 'member.code' : 'member.login');
        }

        $request->session()->put(self::SESSION, $login->id);

        return redirect()->route('member.code');
    }

    public function code(Request $request): View|RedirectResponse
    {
        $login = LoginCode::find($request->session()->get(self::SESSION));

        return $login
            ? view('site.member.code', ['club' => Club::current(), 'phone' => $login->phone])
            : redirect()->route('member.login');
    }

    public function check(Request $request, CheckLoginCode $check): RedirectResponse
    {
        $id = $request->session()->get(self::SESSION);
        if (! LoginCode::whereKey($id)->exists()) {
            return redirect()->route('member.login');
        }

        $typed = $request->input('code');
        $token = $check->handle(Club::current(), $id, is_string($typed) ? $typed : '');
        if ($token === null) {
            return redirect()->route('member.code')
                ->withErrors(['code' => 'That code isn’t right, or it has run out. Check it, or ask for a new one.']);
        }

        $request->session()->forget(self::SESSION);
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

    private function back(string $message, string $route = 'member.login'): RedirectResponse
    {
        return redirect()->route($route)->withErrors(['phone' => $message])->withInput();
    }
}
