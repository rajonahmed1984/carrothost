@php($analytics = \App\Support\Analytics::mode(request()))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    @if ($analytics !== \App\Support\Analytics::FULL)
    {{-- The address may hold a secret: the next page is told only where this site is. --}}
    <meta name="referrer" content="strict-origin">
    @endif
    <meta name="robots" content="noindex, nofollow">
    <meta name="base-path" content="{{ request()->getBaseUrl() }}">
    <title>{{ config('app.name') }}</title>
    @if (config('billing.favicon_path'))
    <link rel="icon" href="{{ \App\Support\Branding::iconUrl() }}">
    @else
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('icon.png') }}" type="image/png">
    @endif
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @if ($analytics === \App\Support\Analytics::FULL)
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ \App\Support\Analytics::GA4_ID }}"></script>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        window['ga-disable-{{ \App\Support\Analytics::GA4_ID }}'] = ['localhost', '127.0.0.1'].includes(location.hostname);
        gtag('config', '{{ \App\Support\Analytics::GA4_ID }}');
    </script>
    <!-- Meta Pixel Code -->
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        !function(f,b,e,v,n,t,s)
        {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
        n.callMethod.apply(n,arguments):n.queue.push(arguments)};
        if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
        n.queue=[];t=b.createElement(e);t.async=!0;
        t.src=v;s=b.getElementsByTagName(e)[0];
        s.parentNode.insertBefore(t,s)}(window, document,'script',
        'https://connect.facebook.net/en_US/fbevents.js');
        fbq('init', '{{ \App\Support\Analytics::META_PIXEL_ID }}');
        fbq('track', 'PageView');
    </script>
    <!-- End Meta Pixel Code -->
    @elseif ($analytics === \App\Support\Analytics::PAY_LINK)
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">window.analyticsIds = { ga4: '{{ \App\Support\Analytics::GA4_ID }}', meta: '{{ \App\Support\Analytics::META_PIXEL_ID }}' };</script>
    @endif
</head>
<body>
    @if ($analytics === \App\Support\Analytics::FULL)
    <noscript><img height="1" width="1" style="display:none"
    src="https://www.facebook.com/tr?id={{ \App\Support\Analytics::META_PIXEL_ID }}&ev=PageView&noscript=1"
    /></noscript>
    @endif
    <div id="root"></div>
</body>
</html>
