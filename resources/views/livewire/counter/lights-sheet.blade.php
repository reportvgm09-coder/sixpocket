@include('livewire.counter.sheet-head', ['eyebrow' => 'This PC', 'heading' => 'Lights and TVs'])

<div class="sheet-body">
    <fieldset class="group">
        <legend>Relay boards</legend>
        @forelse ($boards as $board)
            <div class="lt-board" wire:key="board-{{ $board->id }}">
                <p>
                    <b>{{ $board->name }}</b>
                    <span>{{ $board->address }}</span>
                    @if ($board->last_error)
                        <em class="is-bad">{{ $board->last_error }}</em>
                    @elseif ($board->last_answered_at)
                        <em class="is-ok">Answering</em>
                    @else
                        <em>Not tried yet</em>
                    @endif
                </p>
                @if ($owner)
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="editBoard({{ $board->id }})">Edit</button>
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="removeBoard({{ $board->id }})" wire:confirm="Remove {{ $board->name }}? Its tables lose their relays." wire:loading.attr="disabled">Remove</button>
                @endif
            </div>
        @empty
            <p class="muted-line">{{ $owner ? 'No boards yet. Add the first one below.' : 'No boards yet. The owner can add them here.' }}</p>
        @endforelse
    </fieldset>

    @if ($boards->isNotEmpty())
        <fieldset class="group">
            <legend>Which relay switches what</legend>
            <p class="muted-line">Relay 2 may blink at power-up: fine for a lamp, not for a TV.</p>
            @foreach ($stations as $station)
                @php($channel = $channels->get($station->id))
                <div class="lt-row" wire:key="relay-{{ $station->id }}">
                    <span>{{ $station->name }}<small>{{ $station->game === \App\Enums\Game::Ps5 ? 'TV' : 'Lamp' }}</small></span>
                    @if ($owner)
                        <select class="inp" aria-label="Relay for {{ $station->name }}" wire:change="assignRelay({{ $station->id }}, $event.target.value)">
                            <option value="">No relay</option>
                            @foreach ($boards as $board)
                                <optgroup label="{{ $board->name }}">
                                    @foreach (\App\Models\LightBoard::RELAYS as $relay)
                                        <option value="{{ $board->id }}:{{ $relay }}" @selected($channel?->light_board_id === $board->id && $channel->relay === $relay)>{{ $board->name }} · {{ $relay }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="testLight({{ $station->id }})" wire:loading.attr="disabled" aria-label="Test {{ $station->name }}" @disabled(! $channel)>Test</button>
                    @else
                        <b>{{ $channel ? $boards->firstWhere('id', $channel->light_board_id)?->name.' · '.$channel->relay : 'No relay' }}</b>
                    @endif
                </div>
            @endforeach
        </fieldset>
    @endif

    @if ($owner)
        <form class="group" wire:submit="saveBoard">
            <fieldset class="group">
                <legend>{{ $boardForm['id'] ? 'Edit board' : 'Add a board' }}</legend>
                <label class="field"><span>Name</span>
                    <input class="inp" wire:model="boardForm.name" maxlength="40" placeholder="Tables board" autocomplete="off">
                </label>
                <label class="field"><span>Address on the club's network</span>
                    <input class="inp" wire:model="boardForm.address" maxlength="30" placeholder="192.168.1.50" inputmode="decimal" autocomplete="off">
                </label>
                <label class="field"><span>Board's password</span>
                    <input class="inp" type="password" wire:model="boardForm.password" maxlength="32" autocomplete="new-password" placeholder="{{ $boardForm['id'] ? 'Leave empty to keep it' : '' }}">
                </label>
            </fieldset>
            <button class="btn btn-go btn-block" wire:loading.attr="disabled">{{ $boardForm['id'] ? 'Save changes' : 'Add board' }}</button>
            @if ($boardForm['id'])
                <button type="button" class="btn btn-ghost btn-block" wire:click="newBoard">Cancel</button>
            @endif
        </form>
    @endif
</div>
