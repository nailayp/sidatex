<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menambahkan security response headers standar pada seluruh respons HTTP SIDATEX
 * tanpa memblokir resource Chart.js, Leaflet, tile OpenStreetMap, maupun ekspor dokumen.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);
        View::share('cspNonce', $nonce);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()', false);

        if ($this->shouldAttachHtmlCsp($response)) {
            $response->headers->set('Content-Security-Policy', $this->buildCspPolicy($nonce), false);
        }

        return $response;
    }

    private function shouldAttachHtmlCsp(Response $response): bool
    {
        $disposition = strtolower((string) $response->headers->get('Content-Disposition', ''));
        if (str_contains($disposition, 'attachment')) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($contentType === '' || str_contains($contentType, 'text/html')) {
            return true;
        }

        return false;
    }

    private function buildCspPolicy(string $nonce): string
    {
        $connectSources = ["'self'", 'https://*.tile.openstreetmap.org'];
        $scriptSources = [
            "'self'",
            "'nonce-{$nonce}'",
            "'strict-dynamic'",
            'https://cdn.jsdelivr.net',
            'https://unpkg.com',
            "'report-sample'",
        ];
        $styleSources = ["'self'", "'unsafe-inline'", 'https://unpkg.com'];

        // Izinkan Vite dev server hanya ketika server HMR lokal benar-benar aktif.
        if (app()->environment('local') && file_exists(public_path('hot'))) {
            $scriptSources[] = 'http://localhost:*';
            $scriptSources[] = 'http://127.0.0.1:*';
            $styleSources[] = 'http://localhost:*';
            $styleSources[] = 'http://127.0.0.1:*';
            $connectSources[] = 'ws://localhost:*';
            $connectSources[] = 'ws://127.0.0.1:*';
        }

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            'script-src ' . implode(' ', $scriptSources),
            'style-src ' . implode(' ', $styleSources),
            "img-src 'self' data: blob: https://*.tile.openstreetmap.org",
            "font-src 'self' data:",
            "media-src 'self'",
            'connect-src ' . implode(' ', $connectSources),
        ]);
    }
}
