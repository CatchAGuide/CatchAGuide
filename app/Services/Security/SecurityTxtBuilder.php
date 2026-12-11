<?php

namespace App\Services\Security;

use Illuminate\Support\Carbon;

/**
 * Builds /.well-known/security.txt (RFC 9116) so a researcher who finds a bug knows where to report it.
 * Expires is required and rolls forward on its own, so the file never goes stale.
 */
class SecurityTxtBuilder
{
    public function build(string $host): string
    {
        $contact = (string) config('cag.security_contact');
        $host = preg_replace('/^www\./', '', $host);

        $lines = [
            'Contact: mailto:' . $contact,
            'Expires: ' . Carbon::now('UTC')->addYear()->startOfDay()->format('Y-m-d\TH:i:s\Z'),
            'Preferred-Languages: en, de',
            'Canonical: https://' . $host . '/.well-known/security.txt',
        ];

        return implode("\n", $lines) . "\n";
    }
}
