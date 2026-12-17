{{-- The date range and presets shared by the money reports. --}}
<div class="sp-range">
    <label>
        <span>From</span>
        <x-filament::input.wrapper>
            <x-filament::input type="date" wire:model.live.debounce.600ms="from" />
        </x-filament::input.wrapper>
    </label>
    <label>
        <span>To</span>
        <x-filament::input.wrapper>
            <x-filament::input type="date" wire:model.live.debounce.600ms="to" />
        </x-filament::input.wrapper>
    </label>
    <div class="sp-presets">
        @foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This month', 'last_month' => 'Last month'] as $key => $label)
            <x-filament::button size="sm" color="gray" wire:click="preset('{{ $key }}')">{{ $label }}</x-filament::button>
        @endforeach
    </div>
</div>
