@props(['name', 'label', 'options' => [], 'all' => 'Semua', 'searchable' => false])

@php
    // Nilai tunggal (?status=pending) dan banyak nilai (?status[]=a&status[]=b) sama-sama diterima.
    $selected = array_map('strval', array_values(array_filter((array) request()->query($name), 'is_scalar')));
    $chosen = collect($options)->filter(fn ($text, $value) => in_array((string) $value, $selected, true));
    $summary = match (true) {
        $chosen->isEmpty() => $all,
        $chosen->count() === 1 => $chosen->first(),
        default => $chosen->count() . ' dipilih',
    };
@endphp

<div class="ob-filter-field">
    <span class="ob-filter-label">{{ $label }}</span>
    <details class="ob-check" data-all="{{ $all }}">
        <summary aria-label="{{ $label }}">
            <span class="ob-check-value {{ $chosen->isEmpty() ? '' : 'is-set' }}">{{ $summary }}</span>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </summary>
        <div class="ob-check-panel">
            @if($searchable)
                <input type="search" class="ob-check-search" placeholder="Cari {{ strtolower($label) }}..." aria-label="Cari {{ $label }}">
            @endif
            <div class="ob-check-list">
                @foreach($options as $value => $text)
                    <label class="ob-check-option">
                        <input type="checkbox" name="{{ $name }}[]" value="{{ $value }}" @checked(in_array((string) $value, $selected, true))>
                        <span>{{ $text }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </details>
</div>
