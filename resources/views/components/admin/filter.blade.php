@props(['action', 'searchLabel' => 'Cari', 'searchPlaceholder' => '', 'chips' => []])

{{-- Filter admin yang seragam. Parameter URL: search, lalu checklist name[]. --}}
<form action="{{ $action }}" method="GET" class="ob-filter">
    <div class="ob-filter-grid">
        <label class="ob-filter-field">
            <span class="ob-filter-label">{{ $searchLabel }}</span>
            <input type="search" name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="{{ $searchPlaceholder }}">
        </label>

        {{ $slot }}
    </div>

    <div class="ob-filter-actions">
        <button type="submit" class="btn-primary"><i class="bi bi-funnel"></i> <span>Terapkan</span></button>
        <a href="{{ $action }}" class="ob-filter-reset"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
    </div>
</form>
