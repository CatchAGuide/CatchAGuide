<?php

namespace App\Services\Seo\IndexNow;

use App\Contracts\Seo\IndexNowClientInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * IndexNow over HTTP. Free and keyless apart from our own verification key, which the endpoint
 * checks by fetching https://{host}/{key_file} (served by routes/web/core.php).
 *
 * One attempt per batch, no retry loop: IndexNowSubmitter keeps unsent URLs and offers them
 * again on the next scheduled run.
 */
final class IndexNowHttpClient implements IndexNowClientInterface
{
    public function __construct(
        private readonly string $key,
        private readonly string $keyFile,
        private readonly string $endpoint,
        private readonly int $timeoutSeconds = 15,
    ) {}

    public function submit(string $host, array $urls): bool
    {
        if ($urls === [] || $this->key === '') {
            return false;
        }

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->acceptJson()
                ->asJson()
                ->post($this->endpoint, [
                    'host' => $host,
                    'key' => $this->key,
                    'keyLocation' => 'https://' . $host . '/' . ltrim($this->keyFile, '/'),
                    'urlList' => array_values($urls),
                ]);
        } catch (Throwable $e) {
            Log::warning('indexnow.request_failed', ['host' => $host, 'urls' => count($urls), 'error' => $e->getMessage()]);

            return false;
        }

        // 200 = accepted, 202 = accepted but the key is still being verified.
        if (in_array($response->status(), [200, 202], true)) {
            Log::info('indexnow.submitted', ['host' => $host, 'urls' => count($urls), 'status' => $response->status()]);

            return true;
        }

        // 400 bad request, 403 key not valid, 422 URLs not on host / key mismatch, 429 too many requests.
        Log::warning('indexnow.rejected', [
            'host' => $host,
            'urls' => count($urls),
            'status' => $response->status(),
            'body' => mb_substr((string) $response->body(), 0, 300),
        ]);

        return false;
    }
}
