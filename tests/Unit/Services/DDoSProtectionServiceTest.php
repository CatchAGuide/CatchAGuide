<?php

namespace Tests\Unit\Services;

use App\Services\DDoSProtectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use App\Mail\DDoSAlertMail;

class DDoSProtectionServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        config(['ddos.threat_intelligence.enabled' => false]);
        config(['ddos.notifications.send_on_rate_limit' => true]);
        config(['ddos.notifications.send_on_exploit' => true]);
        config(['ddos.notifications.min_rate_limit_violations_for_alert' => 5]);
    }

    public function test_googlebot_is_allowed_on_catalog_pages(): void
    {
        $result = $this->service()->shouldBlockRequest(
            $this->request('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'),
            $this->searchConfig()
        );

        $this->assertFalse($result['blocked']);
    }

    public function test_googlebot_is_not_blocked_after_user_rate_limit(): void
    {
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 3, 'hour' => 100, 'day' => 100];
        $service = $this->service();
        $bot = $this->request('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');

        for ($i = 0; $i < 4; $i++) {
            $result = $service->shouldBlockRequest($bot, $config);
        }

        $this->assertFalse($result['blocked']);
    }

    public function test_verified_googlebot_is_never_rate_limited_and_touches_no_counters(): void
    {
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 1, 'hour' => 1, 'day' => 1];
        $service = $this->service();
        $bot = $this->request('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');

        for ($i = 0; $i < 300; $i++) {
            $result = $service->shouldBlockRequest($bot, $config);
        }

        $this->assertFalse($result['blocked']);
        $this->assertNull(Cache::get('search_rate_limit_minute_ip_127.0.0.1'));
    }

    public function test_old_block_on_an_ip_does_not_shut_out_verified_googlebot(): void
    {
        Cache::put('search_blocked_ip_127.0.0.1', ['blocked_at' => time(), 'expires_at' => time() + 3600], 3600);

        $result = $this->service()->shouldBlockRequest(
            $this->request('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'),
            $this->searchConfig()
        );

        $this->assertFalse($result['blocked']);
    }

    public function test_social_preview_bot_is_capped_but_never_blocked(): void
    {
        config(['ddos.crawlers.lanes.social' => ['minute' => 2, 'hour' => 100, 'day' => 100]]);
        $service = $this->service();
        $bot = $this->request('facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', '31.13.103.1');

        for ($i = 0; $i < 40; $i++) {
            $result = $service->shouldBlockRequest($bot, $this->searchConfig());
        }

        $this->assertSame('rate_limit_exceeded', $result['reason']);
        $this->assertNull(Cache::get('search_violations_ip_31.13.103.1'));
        $this->assertNull(Cache::get('search_blocked_ip_31.13.103.1'));
    }

    public function test_user_is_rate_limited_without_email_on_first_violation(): void
    {
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 2, 'hour' => 100, 'day' => 100];
        $service = $this->service();
        $user = $this->request('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Safari/605.1.15');

        $this->assertFalse($service->shouldBlockRequest($user, $config)['blocked']);
        $this->assertFalse($service->shouldBlockRequest($user, $config)['blocked']);
        $blocked = $service->shouldBlockRequest($user, $config);

        $this->assertTrue($blocked['blocked']);
        $this->assertSame('rate_limit_exceeded', $blocked['reason']);
        Mail::assertNothingSent();
    }

    public function test_rsiteauditor_uses_seo_lane_and_records_no_violations(): void
    {
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 3, 'hour' => 100, 'day' => 100];
        $service = $this->service();
        $bot = $this->request('Mozilla/5.0 (compatible; RSiteAuditor)', '68.183.49.222');

        for ($i = 0; $i < 10; $i++) {
            $result = $service->shouldBlockRequest($bot, $config);
        }

        $this->assertFalse($result['blocked']);
        $this->assertNull(Cache::get('search_violations_ip_68.183.49.222'));
        Mail::assertNothingSent();
    }

    public function test_rate_limit_window_is_fixed_and_not_extended_by_steady_traffic(): void
    {
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 2, 'hour' => 100, 'day' => 100];
        $service = $this->service();
        $user = $this->request('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Safari/605.1.15', '84.132.124.162');

        $this->assertFalse($service->shouldBlockRequest($user, $config)['blocked']);

        $this->travel(30)->seconds();
        $this->assertFalse($service->shouldBlockRequest($user, $config)['blocked']);
        $this->assertTrue($service->shouldBlockRequest($user, $config)['blocked']);

        // 61s after the first hit the minute window has ended, even though traffic never paused.
        $this->travel(31)->seconds();
        $this->assertFalse($service->shouldBlockRequest($user, $config)['blocked']);
    }

    public function test_requests_denied_by_a_longer_window_do_not_consume_shorter_windows(): void
    {
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 100, 'hour' => 1, 'day' => 100];
        $service = $this->service();
        $user = $this->request('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Safari/605.1.15', '84.132.124.163');

        for ($i = 0; $i < 5; $i++) {
            $service->shouldBlockRequest($user, $config);
        }

        $this->assertSame(1, Cache::get('search_rate_limit_minute_ip_84.132.124.163'));
        $this->assertSame(1, Cache::get('search_rate_limit_hour_ip_84.132.124.163'));
        $this->assertSame(1, Cache::get('search_rate_limit_day_ip_84.132.124.163'));
    }

    public function test_sqli_sortby_is_blocked_and_emails_once(): void
    {
        $request = Request::create('/destination/deutschland/sachsen-anhalt', 'GET', [
            'sortby' => "') AND ('sjceqt'='sjceqt' UNION ALL SELECT NULL,NULL-- ",
        ]);
        $request->headers->set('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Safari/605.1.15');
        $request->server->set('REMOTE_ADDR', '45.86.202.194');

        $result = $this->service()->shouldBlockRequest($request, $this->searchConfig());

        $this->assertTrue($result['blocked']);
        $this->assertSame('suspicious_input', $result['reason']);
        $this->assertSame('sqli', $result['exploit_type']);
        Mail::assertSent(DDoSAlertMail::class, function ($mail) {
            return $mail->alertType === 'SQL Injection Probe';
        });
    }

    public function test_normal_sortby_is_allowed(): void
    {
        $request = Request::create('/destination/deutschland', 'GET', ['sortby' => 'price-asc']);
        $request->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        $request->server->set('REMOTE_ADDR', '84.132.124.162');

        $result = $this->service()->shouldBlockRequest($request, $this->searchConfig());

        $this->assertFalse($result['blocked']);
        Mail::assertNothingSent();
    }

    public function test_rate_limit_email_requires_several_violations(): void
    {
        config(['ddos.notifications.min_rate_limit_violations_for_alert' => 2]);
        $config = $this->searchConfig();
        $config['limits'] = ['minute' => 1, 'hour' => 100, 'day' => 100];
        $service = $this->service();
        $user = $this->request('Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0', '91.62.99.148');

        $service->shouldBlockRequest($user, $config);
        $service->shouldBlockRequest($user, $config);
        Mail::assertNothingSent();

        $service->shouldBlockRequest($user, $config);
        Mail::assertSent(DDoSAlertMail::class, function ($mail) {
            return $mail->alertType === 'Rate Limit Violations';
        });
    }

    private function service(): DDoSProtectionService
    {
        return app(DDoSProtectionService::class);
    }

    private function searchConfig(): array
    {
        return array_merge(config('ddos.contexts.search'), ['context' => 'search']);
    }

    private function request(string $userAgent, string $ip = '127.0.0.1'): Request
    {
        $request = Request::create('/destination/deutschland', 'GET', ['sortby' => 'newest']);
        $request->headers->set('User-Agent', $userAgent);
        $request->server->set('REMOTE_ADDR', $ip);

        return $request;
    }
}
