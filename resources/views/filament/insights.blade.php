{{-- The chart and pivot table: resources/js/admin.js fills them in. --}}
<section class="sp-insights" wire:ignore x-data x-init="window.sixPocketInsights?.($el, $wire)" aria-label="Charts">
    <div class="sp-bar">
        <div class="sp-chips" role="group" aria-label="Days" data-ranges></div>
        <div class="sp-chips" role="group" aria-label="What to show" data-measures></div>
    </div>

    <p class="sp-problem" role="alert" data-problem hidden>The charts couldn't load. <button type="button" class="sp-link" data-retry>Try again</button></p>

    <div class="sp-panel">
        <p class="sp-card-label" data-total-label>Loading…</p>
        <p class="sp-total" data-total>&nbsp;</p>
        <div class="sp-legend" role="group" aria-label="Show or hide" data-legend></div>
        <div class="sp-chart">
            <div data-chart></div>
            <div class="sp-tip" data-tip hidden></div>
            <p class="sp-empty" data-empty hidden>No paid bills in these days.</p>
        </div>
        <p class="sp-small">Tap a bar to see only those days in the table below. Tap a name to hide it.</p>
    </div>

    <div class="sp-panel">
        <div class="sp-chips" role="group" aria-label="Ready-made tables" data-views></div>
        <div class="sp-bar sp-pick">
            <label>Rows <select data-rows></select></label>
            <button type="button" class="sp-chip" data-swap aria-label="Swap rows and columns">⇄ Swap</button>
            <label>Columns <select data-cols></select></label>
            <span data-chosen></span>
        </div>
        <div class="sp-table-wrap"><table class="sp-pivot" data-table></table></div>
        <p class="sp-empty" data-pivot-empty hidden>Nothing to add up here.</p>
        <p class="sp-small" data-both hidden>A bill with both a game and café items counts under each, but once in the totals.</p>
        <p class="sp-small">Darker blue means less, brighter means more. Tap a heading to sort. Takings are after discounts.</p>
    </div>
</section>
