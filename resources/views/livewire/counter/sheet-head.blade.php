<header class="sheet-head">
    <div>
        <p class="eyebrow">{{ $eyebrow }}</p>
        <h2 id="sheet-title">{{ $heading }}</h2>
    </div>
    <button type="button" class="x" wire:click="closeSheet" aria-label="Close">
        <svg aria-hidden="true"><use href="#i-x"/></svg>
    </button>
</header>
