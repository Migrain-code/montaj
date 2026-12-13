{{-- Panel PWA'sı: ana ekrana eklenebilir uygulama ve anlık bildirim. --}}
<link rel="manifest" href="{{ url('/admin-manifest.webmanifest') }}">
<meta name="theme-color" content="#0f2a44">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ site_name() }}">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
@auth
    <meta name="webpush-key" content="{{ app(\App\Services\WebPush\Vapid::class)->publicKey() }}">
    {{-- Oturum değişince (çıkış → giriş) abonelik sunucuya yeniden bildirilsin. --}}
    <meta name="webpush-session" content="{{ substr(hash('sha256', session()->getId()), 0, 16) }}">
@endauth
