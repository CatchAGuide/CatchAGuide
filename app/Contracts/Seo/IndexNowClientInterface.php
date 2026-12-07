<?php

namespace App\Contracts\Seo;

/**
 * Sends URLs to an IndexNow endpoint (Bing, Yandex, Seznam, Naver share one network), so Bing
 * — and through its index Copilot and, in part, ChatGPT search — recrawls them within minutes
 * instead of on its own schedule.
 */
interface IndexNowClientInterface
{
    /**
     * @param  string  $host  The host every URL is on (IndexNow takes one host per request).
     * @param  list<string>  $urls  Absolute URLs on $host, at most 10,000.
     * @return bool  True when the endpoint accepted the batch (HTTP 200/202).
     */
    public function submit(string $host, array $urls): bool;
}
