<x-layouts.auth title="Sign in">
    <x-slot:aside>
        <span class="chip"><svg aria-hidden="true"><use href="#i-shield"/></svg>Staff only</span>
    </x-slot:aside>

    <x-auth.scene />

    <p class="eyebrow">Counter & owner login</p>
    <h1>Sign in</h1>
    <p class="lede">For club staff and the owner. Customers don’t need an account to book.</p>

    @if (session('status'))
        <x-auth.note type="ok" id="status">{{ session('status') }}</x-auth.note>
    @endif
    @error('login')
        <x-auth.note id="login-error">{{ $message }}</x-auth.note>
    @enderror

    <form class="form" method="POST" action="/login" data-auth-form novalidate>
        @csrf
        <label class="field">
            <span>Mobile number or email</span>
            <div class="inp @error('login') bad @enderror">
                <input id="login" name="login" value="{{ old('login') }}" required
                       autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                       placeholder="98765 43210" @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
            </div>
        </label>

        <label class="field">
            <span>Password</span>
            <div class="inp @error('password') bad @enderror">
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <button type="button" class="reveal" data-reveal="password" aria-pressed="false" aria-label="Show password">Show</button>
            </div>
            @error('password') <p class="field-error" id="password-error">{{ $message }}</p> @enderror
        </label>

        <label class="check">
            <input type="checkbox" name="remember" @checked(old('remember', true))>
            Keep me signed in on this device
        </label>

        <button type="submit" class="btn btn-pink" data-busy="Lights on…"><span>Sign in</span><svg aria-hidden="true"><use href="#i-arrow"/></svg></button>
    </form>

    <nav class="links"><a href="/forgot-password">Forgot password?</a></nav>
</x-layouts.auth>
