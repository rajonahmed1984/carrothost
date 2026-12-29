<?php

namespace App\Http\Middleware;

use App\Support\Analytics;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side protection on every response: no framing (clickjacking), no MIME sniffing, HTTPS
 * only once seen over HTTPS, and a Content-Security-Policy that lets scripts load only from this
 * site and from Google's reCAPTCHA, plus GA4 and the Meta Pixel on the pages that report to them.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(32);
        Vite::useCspNonce($nonce);

        $response = $next($request);
        $headers = $response->headers;

        // PHP adds its version on its own; it only helps an attacker pick an exploit.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $headers->remove('X-Powered-By');

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), usb=(), interest-cohort=()');
        // Payment and Google sign-in open in their own window and come back by redirect.
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        // Prevent browsers or shared proxies from caching authenticated or API responses containing PII/secrets.
        if ($request->is('api/*') || $request->user('web') || $request->user('client')) {
            $headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $headers->set('Pragma', 'no-cache');
        }
        if ($request->is('api/*')) {
            $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        }

        if ($this->https($request) && config('security.hsts_max_age') > 0) {
            $headers->set('Strict-Transport-Security', 'max-age='.config('security.hsts_max_age').'; includeSubDomains');
        }

        $mode = config('security.csp');
        if ($mode !== 'off' && ! $headers->has('Content-Security-Policy')) {
            $headers->set($mode === 'report-only' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $this->policy($nonce, $this->https($request), Analytics::mode($request)));
        }

        return $response;
    }

    /** Behind Cloudflare the request may reach PHP as plain HTTP; the site's own URL says what visitors use. */
    private function https(Request $request): bool
    {
        return $request->isSecure() || (app()->isProduction() && str_starts_with((string) config('app.url'), 'https://'));
    }

    private function policy(string $nonce, bool $https, string $analytics): string
    {
        $google = 'https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/ https://recaptcha.google.com/recaptcha/';
        // `*.` does not match the bare analytics.google.com, where GA4 sends most hits; www.google.com/g/collect is its fallback.
        $ga4 = 'https://*.google-analytics.com https://analytics.google.com https://*.analytics.google.com https://www.google.com/g/collect';
        // Admin pages and pages with a secret in their address stay closed to both (App\Support\Analytics).
        // A pay link reports to Meta with an image, which img-src already allows.
        [$tags, $reports] = match ($analytics) {
            Analytics::FULL => [
                ' https://www.googletagmanager.com https://connect.facebook.net',
                " https://www.googletagmanager.com {$ga4} https://www.facebook.com",
            ],
            Analytics::PAY_LINK => [
                ' https://www.googletagmanager.com',
                " https://www.googletagmanager.com {$ga4}",
            ],
            default => ['', ''],
        };
        // The Vite dev server, while it runs on a developer's machine.
        $dev = Vite::isRunningHot() ? ' '.$this->devServer() : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' {$google}{$tags}{$dev}",
            // React sets style attributes, and email previews carry their own inline styles.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$dev}",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob: https:",
            "connect-src 'self' https://www.google.com/recaptcha/{$reports}{$dev}".($dev ? ' '.str_replace('http', 'ws', trim($dev)) : ''),
            "frame-src 'self' {$google}",
            "frame-ancestors 'none'",
            // Payment pages post on to the gateway's own site.
            "form-action 'self' https:",
            "base-uri 'self'",
            "object-src 'none'",
            ...($https ? ['upgrade-insecure-requests'] : []),
        ]);
    }

    private function devServer(): string
    {
        $url = trim((string) @file_get_contents(Vite::hotFile()));

        return $url !== '' ? $url : 'http://localhost:5173';
    }
}
