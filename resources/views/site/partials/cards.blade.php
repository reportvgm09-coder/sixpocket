{{-- One card per station, with its state in words. site.js opens the booking sheet from these. --}}
<div class="rail" id="rail">
    @foreach ($cards as $card)
        <button class="rc" type="button" data-id="{{ $card['id'] }}" data-g="{{ $card['game'] }}" @disabled($card['state'] === 'off')>
            <span class="h"><i class="dot {{ $card['dot'] }}" aria-hidden="true"></i>{{ $card['name'] }}</span>
            <small class="{{ $card['dot'] }}-c">{{ $card['note'] }}</small>
            <span class="p">{{ $card['price']['amount'] }} <em>{{ $card['price']['per'] }}</em></span>
        </button>
    @endforeach
</div>
