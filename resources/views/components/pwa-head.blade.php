<meta name="theme-color" content="#274E86">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="manifest" href="{{ asset('manifest.json') }}">
<link rel="apple-touch-icon" sizes="192x192" href="{{ asset('assets/icon-192.png') }}">
<script src="{{ asset('js/live.js') }}?v={{ filemtime(public_path('js/live.js')) }}" defer></script>
<script src="{{ asset('js/keep-position.js') }}?v={{ filemtime(public_path('js/keep-position.js')) }}" defer></script>
