<x-layouts.auth title="New password">
    <p class="eyebrow" style="margin-top:28px">Counter & owner login</p>
    <h1>New password</h1>
    <p class="lede">Choose a password you don’t use anywhere else.</p>

    @error('email')
        <x-auth.note>{{ $message }}</x-auth.note>
    @enderror

    <form class="form" method="POST" action="/reset-password" data-auth-form novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="email" value="{{ old('email', $email) }}">

        <label class="field">
            <span>New password</span>
            <div class="inp @error('password') bad @enderror">
                <input id="password" name="password" type="password" required autocomplete="new-password"
                       aria-describedby="password-hint @error('password') password-error @enderror">
                <button type="button" class="reveal" data-reveal="password" aria-pressed="false" aria-label="Show password">Show</button>
            </div>
            <p class="hint" id="password-hint">At least 8 characters.</p>
            @error('password') <p class="field-error" id="password-error">{{ $message }}</p> @enderror
        </label>

        <label class="field">
            <span>Type it again</span>
            <div class="inp">
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            </div>
        </label>

        <button type="submit" class="btn btn-pink" data-busy="Saving…"><span>Save new password</span><svg aria-hidden="true"><use href="#i-arrow"/></svg></button>
    </form>
</x-layouts.auth>
