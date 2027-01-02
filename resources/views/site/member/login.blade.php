{{-- The website's first page, and where a member signs in. Guests go on to the tables. --}}
<x-layouts.site
    :title="$start ? 'The Six Pocket · Snooker, pool & PS5 · Book online' : 'Member login · The Six Pocket'"
    :description="$start ? 'Snooker, pool and PS5 with a café. Sign in or book as a guest, and pay at the club.' : null"
    :robots="$start ? null : 'noindex'"
    class="page-member page-login">
    <div class="shell">
        @include('site.partials.header')

        <main class="page member-page login">
            <h1 class="page-h">Your table<br><b>is waiting.</b></h1>
            <p class="lead">Snooker, pool and PS5 club. Pay after you play.</p>

            <form method="POST" action="{{ route('member.login') }}">
                @csrf
                <label class="field @error('phone') bad @enderror">
                    <span>Mobile number</span>
                    <span class="inp"><em>+91</em><input name="phone" type="tel" inputmode="numeric" autocomplete="username" maxlength="16" required value="{{ is_string(old('phone')) ? old('phone') : '' }}" @error('phone') aria-invalid="true" aria-describedby="phone-err" @enderror></span>
                    @error('phone')
                        <p class="err" id="phone-err" role="alert">{{ $message }}</p>
                    @enderror
                </label>
                <label class="field @error('code') bad @enderror">
                    <span>Member code</span>
                    <span class="inp"><input name="code" type="password" inputmode="numeric" autocomplete="current-password" maxlength="10" placeholder="6 digits" required @error('code') aria-invalid="true" aria-describedby="code-err" @enderror></span>
                    @error('code')
                        <p class="err" id="code-err" role="alert">{{ $message }}</p>
                    @enderror
                </label>
                <button class="btn btn-pink" type="submit">Sign in</button>
            </form>
            <p class="cancel-note">Lost your code? Ask the club for a new one.</p>
            <p class="or"><span>or</span></p>
            <a class="btn btn-guest" href="{{ route('home') }}">Book as guest <svg aria-hidden="true"><use href="#i-arrow"/></svg></a>
            <p class="cancel-note">No sign-up needed. To become a member, ask at the counter.</p>
        </main>
    </div>
</x-layouts.site>
