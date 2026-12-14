<x-layouts.auth title="Forgot password">
    <p class="eyebrow" style="margin-top:28px">Counter & owner login</p>
    <h1>Forgot password?</h1>
    <p class="lede">Enter the email on your login and we’ll send a link to set a new password. Staff who sign in with a mobile number: ask the owner to reset it.</p>

    @if (session('status'))
        <x-auth.note type="ok" id="status">{{ session('status') }}</x-auth.note>
    @endif

    <form class="form" method="POST" action="/forgot-password" data-auth-form novalidate>
        @csrf
        <label class="field">
            <span>Email</span>
            <div class="inp @error('email') bad @enderror">
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email"
                       autocapitalize="none" spellcheck="false" placeholder="you@example.com"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            </div>
            @error('email') <p class="field-error" id="email-error">{{ $message }}</p> @enderror
        </label>

        <button type="submit" class="btn btn-pink" data-busy="Sending…"><span>Send me a link</span><svg aria-hidden="true"><use href="#i-arrow"/></svg></button>
    </form>

    <nav class="links"><a href="/login">Back to sign in</a></nav>
</x-layouts.auth>
