<?php

declare(strict_types=1);

namespace App\Infrastructure;

interface HttpClientInterface
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, contentType: string|null}|null
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutSeconds = 5,
    ): ?array;
}
