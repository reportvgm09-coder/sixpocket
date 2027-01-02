{{-- The booking sheet. Hidden and inert until site.js opens it; the steps are filled in by sheet.js. --}}
<div class="scrim" id="scrim"></div>
<section class="sheet" id="sheet" role="dialog" aria-modal="true" aria-labelledby="shTitle" inert>
    <span class="grab" aria-hidden="true"></span>
    {{-- One scroller for the lot: the picture scrolls away with the form, and the title stays. --}}
    <div class="sh-scroll" id="shScroll">
    <div class="sh-top">
        <div><p class="k" id="shK">Step 1 of 2 · Pick a time</p><h3 id="shTitle">Book a table</h3></div>
        <button type="button" class="x" id="shX" aria-label="Close"><svg aria-hidden="true"><use href="#i-x"/></svg></button>
    </div>
    <div class="sh-hero" id="shHero">
        <div class="hero-wrap" aria-hidden="true"><div class="hero-t" id="heroT"><div class="st" id="heroSt"></div></div></div>
        <div class="ovl" id="heroOvl" aria-hidden="true"></div>
        <p class="hero-cap" id="heroCap"></p>
    </div>
    <div class="steps" aria-hidden="true"><i class="on"></i><i></i><i></i></div>

    <div class="sh-body" id="p1">
        <div class="seg" id="game" role="group" aria-label="Game">
            @foreach ($games as $game)
                <button type="button" data-g="{{ $game['game'] }}">{{ $game['label'] }}</button>
            @endforeach
        </div>
        @isset($rates['ps5'])
            <div id="playersWrap" hidden>
                <p class="lbl">Players</p>
                <div class="seg two" id="players" role="group" aria-label="Players">
                    @foreach ($rates['ps5'] as $mode => $paise)
                        <button type="button" data-m="{{ $mode }}">{{ ucfirst($mode) }}<small>{{ \App\Support\Money::format($paise) }} / hr</small></button>
                    @endforeach
                </div>
            </div>
        @else
            <div id="playersWrap" hidden><div id="players"></div></div>
        @endisset
        <p class="lbl">Table <span>Pick one, or let us choose</span></p>
        <div class="tables" id="tables" role="group" aria-label="Table"></div>
        <p class="lbl">Date</p>
        <div class="dates" id="dates" role="group" aria-label="Date"></div>
        <p class="lbl">Start time <span id="takenNote"></span></p>
        <p class="note bad" id="notice" role="alert" hidden></p>
        <div class="times" id="times" role="group" aria-label="Start time"></div>
        <p class="lbl">How long?</p>
        <div class="durs" id="durs" role="group" aria-label="How long"></div>
    </div>

    <div class="sh-body" id="p2" hidden>
        <button type="button" class="chg" id="back"><svg width="16" height="16" aria-hidden="true"><use href="#i-back"/></svg>Change time</button>
        <div class="recap" id="recap"></div>
        <p class="as-member" id="asMember" hidden>Booking as <b id="memberName"></b></p>
        <label class="field" id="fPhone">
            <span>Mobile number</span>
            <div class="inp"><em>+91</em><input id="ph" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16" placeholder="98765 43210" aria-describedby="phErr"></div>
            <p class="err" id="phErr" role="alert" hidden></p>
        </label>
        <label class="field" id="fName">
            <span>Your name <i>optional</i></span>
            <div class="inp"><input id="nm" name="name" autocomplete="name" maxlength="40" placeholder="So we can call you by name" aria-describedby="nmErr"></div>
            <p class="err" id="nmErr" role="alert" hidden></p>
        </label>
        <label class="hp" aria-hidden="true">Website <input id="website" name="website" tabindex="-1" autocomplete="off"></label>
        <div class="note"><svg width="18" height="18" aria-hidden="true"><use href="#i-shield"/></svg><span>No sign-up and no advance payment. You pay at the club after you play.</span></div>
        <div class="note bad" id="bookErr" role="alert" hidden></div>
        @if ($messages)
            <p class="agree">We’ll send your booking details on WhatsApp.</p>
        @endif
        <p class="agree">By booking you agree to our <a href="{{ route('privacy') }}" target="_blank">privacy notice</a>.</p>
    </div>

    <div class="sh-body" id="p3" hidden>
        <div class="done">
            <h3><svg class="ok" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>You're booked!</h3>
            <p>Show this code at the counter</p>
            <div class="code"><small>Booking code</small><b id="doneCode"></b></div>
            <div class="recap" id="recap2"></div>
            <div class="note warn"><span id="held"></span></div>
            <div class="done-acts">
                <a class="btn btn-wa" id="share" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#i-wa"/></svg>Share on WhatsApp</a>
                <div class="row">
                    <a class="btn btn-ghost" id="dirs" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#i-pin"/></svg>Directions</a>
                    <a class="btn btn-ghost" id="cal"><svg aria-hidden="true"><use href="#i-cal"/></svg>Calendar</a>
                </div>
                <a class="again" id="mine">Your booking page · cancel or share</a>
            </div>
        </div>
    </div>

    </div>

    <div class="sh-foot" id="shFoot">
        <div class="sum"><b id="sumP"></b><small id="sumT"></small></div>
        <button type="button" class="btn btn-pink" id="next">Continue</button>
        <div class="pot" id="pot" hidden>
            <span class="pot-hint" role="status">Slide to confirm</span>
            <button type="button" class="pocket" id="pocket" aria-label="Confirm booking"></button>
            <span class="ball8" aria-hidden="true"><i><b>8</b></i></span>
        </div>
    </div>
</section>
