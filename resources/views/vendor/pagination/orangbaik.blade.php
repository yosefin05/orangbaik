@if ($paginator->hasPages())
    <nav class="ob-pagination" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="ob-page is-disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
        @else
            <a class="ob-page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya"><i class="bi bi-chevron-left"></i></a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="ob-page is-disabled">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="ob-page is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="ob-page" href="{{ $url }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="ob-page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya"><i class="bi bi-chevron-right"></i></a>
        @else
            <span class="ob-page is-disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
        @endif
    </nav>
@endif
