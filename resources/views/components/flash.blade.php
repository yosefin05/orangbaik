@props(['only' => ['success', 'error', 'warning', 'info']])
@php($__messages = array_filter(array_combine($only, array_map(fn ($type) => session($type), $only))))
@if ($__messages)
    <div class="ob-flash" aria-live="polite">
        @foreach ($__messages as $type => $message)
            <div class="ob-flash-item is-{{ $type }}" role="{{ in_array($type, ['error', 'warning']) ? 'alert' : 'status' }}">
                <p>{{ $message }}</p>
                <button type="button" aria-label="Tutup notifikasi" onclick="this.parentElement.remove()">&times;</button>
            </div>
        @endforeach
    </div>
@endif
