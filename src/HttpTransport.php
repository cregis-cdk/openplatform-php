<?php

declare(strict_types=1);

namespace CregisCdk\OpenPlatform;

/**
 * Pluggable HTTP transport. Inject a custom implementation into
 * {@see CregisCdkClient} or {@see Config} for tests (no network required).
 */
interface HttpTransport
{
    /**
     * Execute the request and return the raw response.
     *
     * @throws SDKException on transport failures (timeout / network error)
     */
    public function send(HttpRequest $request): HttpResponse;
}
