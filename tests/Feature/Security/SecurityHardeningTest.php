<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustProxies;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Covers the Dec 2026 hardening (Trello #994): global security headers,
 * TrustProxies driven by TRUSTED_PROXIES, and the public/.htaccess PHP block.
 *
 * Middleware is driven directly: a probe route registered in a test lands behind the
 * catalog catch-alls and 404s.
 */
class SecurityHardeningTest extends TestCase
{
    private function headersFor(?Response $response = null): Response
    {
        return app(SecurityHeaders::class)->handle(
            Request::create('/'),
            fn () => $response ?? response('ok')
        );
    }

    public function test_security_headers_middleware_is_global(): void
    {
        $this->assertTrue(app(Kernel::class)->hasMiddleware(SecurityHeaders::class));
    }

    public function test_responses_carry_security_headers(): void
    {
        $headers = $this->headersFor()->headers;

        $this->assertSame('SAMEORIGIN', $headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $headers->get('Referrer-Policy'));
        $this->assertSame('max-age=31536000', $headers->get('Strict-Transport-Security'));
        $this->assertNotEmpty($headers->get('Permissions-Policy'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $headers->get('Content-Security-Policy-Report-Only'));
        $this->assertFalse($headers->has('Content-Security-Policy'));
    }

    public function test_real_request_gets_the_headers(): void
    {
        // Any response, even a 404, passes through the global middleware stack.
        $this->get('/__no-such-page-security-check')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_csp_can_be_enforced(): void
    {
        config(['security_headers.csp_enforce' => true]);

        $headers = $this->headersFor()->headers;

        $this->assertNotEmpty($headers->get('Content-Security-Policy'));
        $this->assertFalse($headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_header_set_by_the_response_is_kept(): void
    {
        $response = $this->headersFor(response('ok')->header('X-Frame-Options', 'DENY'));

        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
    }

    public function test_headers_can_be_disabled(): void
    {
        config(['security_headers.enabled' => false]);

        $this->assertFalse($this->headersFor()->headers->has('X-Frame-Options'));
    }

    /** Client IP as the app sees it after TrustProxies ran. */
    private function ipSeenThrough(array|string|null $trustedProxies): string
    {
        config(['cag.trusted_proxies' => $trustedProxies]);

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
        ]);

        return app(TrustProxies::class)->handle($request, fn (Request $r) => response($r->ip()))->getContent();
    }

    public function test_forwarded_for_is_ignored_without_trusted_proxies(): void
    {
        $this->assertSame('203.0.113.10', $this->ipSeenThrough(null));
    }

    public function test_forwarded_for_is_used_from_a_listed_proxy(): void
    {
        $this->assertSame('198.51.100.7', $this->ipSeenThrough(['203.0.113.10']));
    }

    public function test_forwarded_for_is_ignored_from_an_unlisted_address(): void
    {
        $this->assertSame('203.0.113.10', $this->ipSeenThrough(['10.0.0.1']));
    }

    public function test_security_txt_names_a_contact_and_a_future_expiry(): void
    {
        config(['cag.security_contact' => 'security@example.com']);

        $response = $this->get('https://www.catchaguide.de/.well-known/security.txt');

        $response->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringContainsString("Contact: mailto:security@example.com\n", $body);
        $this->assertStringContainsString("Canonical: https://catchaguide.de/.well-known/security.txt\n", $body);
        $this->assertMatchesRegularExpression('/^Expires: (\S+)$/m', $body);
        preg_match('/^Expires: (\S+)$/m', $body, $m);
        $expires = Carbon::parse($m[1]);
        $this->assertTrue($expires->isFuture());
        $this->assertTrue($expires->lessThanOrEqualTo(now()->addYear()->addDay()), 'RFC 9116: expiry at most a year out');
    }

    public function test_root_htaccess_sends_everything_to_public(): void
    {
        // Production serves the project root; existing root files (vendor/, phpunit.xml, …) must not be reachable.
        $htaccess = file_get_contents(base_path('.htaccess'));

        $this->assertStringContainsString("RewriteCond %{REQUEST_URI} !^/public/\n    RewriteRule ^(.*)$ /public/$1 [L]", str_replace("\r\n", "\n", $htaccess));
        $this->assertStringNotContainsString('RewriteCond %{REQUEST_FILENAME} !-f', $htaccess);

        preg_match('/<FilesMatch "([^"]+)">/', $htaccess, $m);
        $deny = '#' . $m[1] . '#';
        foreach (['.env', 'composer.lock', 'package-lock.json', 'phpunit.xml', 'phpunit.xml.bak', 'artisan', 'README.md', 'deploy.yml'] as $file) {
            $this->assertSame(1, preg_match($deny, $file), "$file should be denied");
        }
        foreach (['index.php', 'app.js', 'app.css', 'mix-manifest.json', 'manifest.json', 'sitemap.xml', 'photo.webp'] as $file) {
            $this->assertSame(0, preg_match($deny, $file), "$file should stay reachable");
        }
    }

    public function test_public_htaccess_blocks_php_other_than_the_front_controller(): void
    {
        $htaccess = file_get_contents(public_path('.htaccess'));
        $rule = 'RewriteRule ^(?!index\.php$).*\.(php[0-9]?|phtml|phar|pht|phps)$ - [F,L,NC]';
        $this->assertStringContainsString($rule, $htaccess);

        // The rule's pattern itself: blocks planted scripts, keeps index.php reachable.
        $pattern = '#^(?!index\.php$).*\.(php[0-9]?|phtml|phar|pht|phps)$#i';
        $this->assertSame(1, preg_match($pattern, 'images/1700000000_shell.php'));
        $this->assertSame(1, preg_match($pattern, 'uploads/profile_images/x.PHAR'));
        $this->assertSame(1, preg_match($pattern, 'images/index.php'));
        $this->assertSame(0, preg_match($pattern, 'index.php'));
        $this->assertSame(0, preg_match($pattern, 'images/photo.webp'));
    }
}
