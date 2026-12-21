{{-- Navigasi bagian Payment. Dua sistem berbeda sengaja dipisah: provider (Midtrans/Flip) vs rekening transfer manual. --}}
<nav class="ds-tabs" aria-label="Bagian pembayaran">
    <a href="{{ route('admin.payment.gateway.index') }}"
       class="{{ request()->routeIs('admin.payment.gateway.*') ? 'is-active' : '' }}"
       @if(request()->routeIs('admin.payment.gateway.*')) aria-current="page" @endif>
        <i class="bi bi-plug"></i> Provider &amp; metode pembayaran
    </a>
    <a href="{{ route('admin.payment.channel.index') }}"
       class="{{ request()->routeIs('admin.payment.channel.*') ? 'is-active' : '' }}"
       @if(request()->routeIs('admin.payment.channel.*')) aria-current="page" @endif>
        <i class="bi bi-bank"></i> Rekening transfer manual
    </a>
</nav>
