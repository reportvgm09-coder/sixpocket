<x-layouts.auth title="Connect this PC">
    <x-slot:aside>
        <span class="chip"><svg aria-hidden="true"><use href="#i-shield"/></svg>First run</span>
    </x-slot:aside>

    <x-auth.scene />

    <p class="eyebrow">Club PC</p>
    <h1>Connect this PC</h1>
    <p class="lede">This PC will run the club’s counter. The owner gets a pairing code from the website for it.</p>

    @error('code')
        <x-auth.note id="code-error">{{ $message }}</x-auth.note>
    @enderror
    @error('website')
        <x-auth.note id="website-error">{{ $message }}</x-auth.note>
    @enderror

    <form class="form" method="POST" action="/setup" data-auth-form novalidate>
        @csrf
        <label class="field">
            <span>Website address</span>
            <div class="inp @error('website') bad @enderror">
                <input id="website" name="website" type="url" value="{{ old('website', $website) }}" required
                       autocapitalize="none" autocorrect="off" spellcheck="false"
                       @error('website') aria-invalid="true" aria-describedby="website-error" @enderror>
            </div>
        </label>

        <label class="field">
            <span>Pairing code</span>
            <div class="inp @error('code') bad @enderror">
                <input id="code" name="code" value="{{ old('code') }}" required
                       autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false"
                       placeholder="ABCD-2345" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            </div>
        </label>

        <p class="lede" data-working hidden role="status">Connecting… downloading tables, prices, staff logins and bookings</p>

        <button type="submit" class="btn btn-pink" data-busy="Connecting…"><span>Connect</span><svg aria-hidden="true"><use href="#i-arrow"/></svg></button>
    </form>
</x-layouts.auth>
