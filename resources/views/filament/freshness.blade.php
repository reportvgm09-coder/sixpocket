@if ($notice)
    <div class="sp-freshness" role="status">
        <x-filament::icon icon="heroicon-o-signal-slash" class="sp-freshness-icon" />
        <p>{{ $notice }}</p>
    </div>
@endif
