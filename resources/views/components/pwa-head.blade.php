<meta name="theme-color" content="#020617">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="GLP Control">
<meta name="application-name" content="GLP Control">
<meta name="format-detection" content="telephone=no">
<meta name="service-worker-url" content="{{ asset('sw.js') }}">
<meta name="service-worker-scope" content="{{ asset('/') }}">
<link rel="manifest" href="{{ asset('manifest.json') }}">
<link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
@vite('resources/js/pwa.js')
