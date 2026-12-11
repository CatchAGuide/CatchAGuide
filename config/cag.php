<?php

return [

  'contact_num' => env('CONTACT_NUM', ''),

  'en_app_url' => rtrim(env('EN_APP_URL', 'https://www.catchaguide.com'), '/'),
  'de_app_url' => rtrim(env('DE_APP_URL', 'https://www.catchaguide.de'), '/'),

  'pricing' => [
    'cat_0' => (float) env('PRICE_CAT_0', 0),
    'cat_1' => (float) env('PRICE_CAT_1', 350),
    'cat_2' => (float) env('PRICE_CAT_2', 1500),
    'cat_0_fee' => (float) env('PRICE_CAT_0_FEE', 0.10),
    'cat_1_fee' => (float) env('PRICE_CAT_1_FEE', 0.075),
    'cat_2_fee' => (float) env('PRICE_CAT_2_FEE', 0.003),
  ],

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
