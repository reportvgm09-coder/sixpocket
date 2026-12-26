<x-layouts.site title="Enter your code · The Six Pocket" robots="noindex" class="page-member">
    <div class="shell">
        @include('site.partials.header')

        <main class="page member-page">
            <p class="eyebrow">Members</p>
            <h1 class="page-h">Enter your code</h1>
            <p class="lead">For <b>{{ App\Support\IndianMobile::display($phone) }}</b>. If this number is a member’s, a code is on its way. Not a member? Ask at the counter, or book with just your number.</p>

            @error('phone')
                <p class="note warn" role="alert">{{ $message }}</p>
            @enderror

            <form method="POST" action="{{ route('member.code') }}">
                @csrf
                <label class="field @error('code') bad @enderror">
                    <span>6-digit code</span>
                    <span class="inp inp-code"><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus @error('code') aria-invalid="true" aria-describedby="code-err" @enderror></span>
                    @error('code')
                        <p class="err" id="code-err" role="alert">{{ $message }}</p>
                    @enderror
                </label>
                <button class="btn btn-pink" type="submit">Sign in</button>
            </form>

            <form class="cancel" method="POST" action="{{ route('member.login') }}">
                @csrf
                <input type="hidden" name="phone" value="{{ $phone }}">
                <button class="btn btn-quiet" type="submit">Send a new code</button>
            </form>
            <a class="again" href="{{ route('member.login') }}">Use another number</a>
        </main>
    </div>
</x-layouts.site>
