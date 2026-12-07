<?php

namespace Tests\Feature\Seo;

use App\Services\Seo\IndexNow\IndexNowHttpClient;
use App\Services\Seo\IndexNow\IndexNowSubmitter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    public function test_key_file_is_404_until_a_key_is_configured(): void
    {
        config(['services.indexnow.key' => '']);

        $this->get('http://catchaguide.de/indexnow-key.txt')->assertNotFound();
    }

    public function test_key_file_serves_the_key_as_plain_text_on_both_domains(): void
    {
        config(['services.indexnow.key' => 'a1b2c3d4e5f60718293a4b5c6d7e8f90']);

        foreach (['http://catchaguide.de', 'http://catchaguide.com'] as $base) {
            $response = $this->get($base . '/indexnow-key.txt');
            $response->assertOk();
            $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
            $this->assertSame('a1b2c3d4e5f60718293a4b5c6d7e8f90', $response->getContent());
        }
    }

    public function test_client_posts_host_key_location_and_urls(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);

        $client = new IndexNowHttpClient('k3y-value-123', 'indexnow-key.txt', 'https://api.indexnow.org/indexnow');

        $this->assertTrue($client->submit('catchaguide.de', ['https://catchaguide.de/guidings/offer/a']));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.indexnow.org/indexnow'
            && $request['host'] === 'catchaguide.de'
            && $request['key'] === 'k3y-value-123'
            && $request['keyLocation'] === 'https://catchaguide.de/indexnow-key.txt'
            && $request['urlList'] === ['https://catchaguide.de/guidings/offer/a']);
    }

    public function test_client_reports_a_rejection_without_throwing(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('Key not valid', 403)]);

        $client = new IndexNowHttpClient('k3y-value-123', 'indexnow-key.txt', 'https://api.indexnow.org/indexnow');

        $this->assertFalse($client->submit('catchaguide.de', ['https://catchaguide.de/a']));
    }

    public function test_command_is_a_no_op_while_disabled(): void
    {
        config(['services.indexnow.enabled' => false]);
        $this->app->forgetInstance(IndexNowSubmitter::class);
        Http::fake();

        $this->artisan('indexnow:submit')
            ->expectsOutputToContain('IndexNow is disabled')
            ->assertSuccessful();

        Http::assertNothingSent();
    }
}
