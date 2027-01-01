<?php

/*
 * Response headers added by App\Http\Middleware\SecurityHeaders to every
 * response the app renders. A header a response already carries is kept.
 * Set a value to null/empty to drop that header.
 */

return [

    'enabled' => env('SECURITY_HEADERS_ENABLED', true),

    // Browsers only honour HSTS over HTTPS, so sending it on local HTTP is harmless.
    // No includeSubDomains/preload until every subdomain is confirmed HTTPS-only.
    'hsts' => env('SECURITY_HEADERS_HSTS', 'max-age=31536000'),

    'headers' => [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self), payment=(self)',
    ],

    // Content-Security-Policy starts in report-only mode: GTM loads third-party tags
    // whose sources change, so a strict enforced policy would break tracking.
    // Set SECURITY_HEADERS_CSP_ENFORCE=true once the browser console shows no reports.
    'csp' => env('SECURITY_HEADERS_CSP', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'"),
    'csp_enforce' => env('SECURITY_HEADERS_CSP_ENFORCE', false),

];
