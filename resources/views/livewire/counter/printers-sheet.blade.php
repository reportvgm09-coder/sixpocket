@include('livewire.counter.sheet-head', ['eyebrow' => 'This PC', 'heading' => 'Printers'])

<div class="sheet-body">
    @if (! $printers)
        <p class="muted-line">Windows shows no printers. Check the printer is on and its driver is installed, then open this again.</p>
    @endif
    @foreach (['bill' => 'Bills', 'kitchen' => 'Kitchen slips'] as $which => $label)
        @php($current = $chosen[$which])
        <fieldset class="group" wire:key="printer-{{ $which }}">
            <legend>{{ $label }}</legend>
            <select class="inp" aria-label="Printer for {{ strtolower($label) }}" wire:change="choosePrinter('{{ $which }}', $event.target.value)">
                <option value="">Not chosen</option>
                @foreach ($printers as $printer)
                    <option value="{{ $printer['name'] }}" @selected($printer['name'] === $current)>{{ $printer['label'] }}</option>
                @endforeach
                @if ($current && ! in_array($current, array_column($printers, 'name'), true))
                    <option value="{{ $current }}" selected>{{ $current }} (not found)</option>
                @endif
            </select>
            <button type="button" class="btn btn-ghost btn-block" wire:click="testPrint('{{ $which }}')" wire:loading.attr="disabled">Test print</button>
        </fieldset>
    @endforeach
</div>
