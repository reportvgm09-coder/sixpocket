@if ($kitchen && $kitchen['count'])
    <div class="kitchen-box">
        <p><b>{{ $kitchen['count'] }} {{ Str::plural('item', $kitchen['count']) }} not sent to the kitchen</b></p>
        <input class="inp" wire:model="kitchenNote" maxlength="120" placeholder="Note for the kitchen, e.g. less spicy" aria-label="Note for the kitchen">
        <button type="button" class="btn btn-kitchen btn-lg btn-block" wire:click="sendToKitchen" wire:loading.attr="disabled">
            <svg aria-hidden="true"><use href="#i-cup"/></svg>Send to kitchen
        </button>
    </div>
@endif
