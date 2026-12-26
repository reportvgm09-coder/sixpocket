<x-layouts.site title="Member login · The Six Pocket" robots="noindex" class="page-member">
    <div class="shell">
        @include('site.partials.header')

        <main class="page member-page">
            <p class="eyebrow">Members</p>
            <h1 class="page-h">Sign in</h1>

            @if ($available)
                <p class="lead">We’ll send a 6-digit code to your WhatsApp.</p>
                <form method="POST" action="{{ route('member.login') }}">
                    @csrf
                    <label class="field @error('phone') bad @enderror">
                        <span>Mobile number</span>
                        <span class="inp"><em>+91</em><input name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16" required value="{{ is_string(old('phone')) ? old('phone') : '' }}" @error('phone') aria-invalid="true" aria-describedby="phone-err" @enderror></span>
                        @error('phone')
                            <p class="err" id="phone-err" role="alert">{{ $message }}</p>
                        @enderror
                    </label>
                    <button class="btn btn-pink" type="submit">Send code</button>
                </form>
                <p class="cancel-note">Not a member? Ask at the counter, or just book with your number.</p>
            @else
                <p class="note warn" role="status">{{ App\Members\SendLoginCode::DOWN }}</p>
            @endif

            <a class="again" href="{{ route('home') }}#book">Book a table <svg aria-hidden="true"><use href="#i-arrow"/></svg></a>
        </main>
    </div>
</x-layouts.site>
