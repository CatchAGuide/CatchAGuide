<?php

return [

  'contact_num' => env('CONTACT_NUM', ''),

  'en_app_url' => rtrim(env('EN_APP_URL', 'https://www.catchaguide.com'), '/'),
  'de_app_url' => rtrim(env('DE_APP_URL', 'https://www.catchaguide.de'), '/'),

  'site_storage' => env('SITE_STORAGE', 'local'),
  'site_key' => env('SITE_KEY', ''),

  // Proxies allowed to set X-Forwarded-* headers (App\Http\Middleware\TrustProxies).
  // Comma-separated IPs/CIDRs, or "*" only if the app is reachable solely through the proxy.
  // Empty = trust none: $request->ip() is the connecting address.
  'trusted_proxies' => (static function (?string $value) {
      $value = trim((string) $value);
      if ($value === '') {
          return null;
      }
      if ($value === '*' || $value === '**') {
          return $value;
      }

      return array_values(array_filter(array_map('trim', explode(',', $value))));
  })(env('TRUSTED_PROXIES')),

  // Where security reports go: /.well-known/security.txt and the guide anti-phishing notice.
  'security_contact' => env('SECURITY_CONTACT') ?: env('TO_MAIL', 'info@catchaguide.com'),

];
