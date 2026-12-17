{{-- What the counter needs before it can take payment (admin design, 9.1). --}}
@php($done = ! in_array(false, $checklist, true))
<x-filament::section :heading="$done ? 'Ready to take payment' : 'Before the counter can take payment'" :icon="$done ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'" :icon-color="$done ? 'success' : 'warning'">
    <ul style="display:grid;gap:.35rem;margin:0;padding:0;list-style:none">
        @foreach ($checklist as $item => $ok)
            <li style="display:flex;gap:.5rem;align-items:center">
                <span aria-hidden="true" style="color:{{ $ok ? 'var(--success-500, #22c55e)' : 'var(--warning-500, #f59e0b)' }}">{{ $ok ? '✓' : '•' }}</span>
                <span>{{ $item }}</span>
                <span style="opacity:.6;font-size:.85em">{{ $ok ? 'done' : 'missing' }}</span>
            </li>
        @endforeach
    </ul>
    @unless ($checklist['GST details'] ?? true)
        <p style="margin:.6rem 0 0;opacity:.75;font-size:.9em">Fill in the legal name, GSTIN, address, state and state code below.</p>
    @endunless
</x-filament::section>
