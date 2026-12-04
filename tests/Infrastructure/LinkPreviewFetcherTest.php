<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use App\Infrastructure\HttpClientInterface;
use App\Infrastructure\LinkPreviewFetcher;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class LinkPreviewFetcherTest extends TestCase
{
    public function testExtractsOgpMetadataFromHtml(): void
    {
        $html = <<<'HTML'
<!doctype html>
<html>
<head>
  <title>Fallback Title</title>
  <meta property="og:title" content="PHP 8.6 Release Notes &amp; Features" />
  <meta property="og:description" content="PHP 8.6 の新機能まとめ" />
  <meta property="og:image" content="/images/ogp.png" />
  <meta property="og:site_name" content="Example Tech" />
</head>
<body></body>
</html>
HTML;

        $http = new class ($html) implements HttpClientInterface {
            public function __construct(private readonly string $html) {}

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                return [
                    'status' => 200,
                    'body' => $this->html,
                    'contentType' => 'text/html; charset=UTF-8',
                ];
            }
        };

        $fetcher = new LinkPreviewFetcher(
            httpClient: $http,
            ipResolver: static fn (string $host): array => ['93.184.216.34'],
        );

        $preview = $fetcher->fetch('https://example.com/articles/1');
        self::assertSame('https://example.com/articles/1', $preview['url']);
        self::assertSame('PHP 8.6 Release Notes & Features', $preview['title']);
        self::assertSame('PHP 8.6 の新機能まとめ', $preview['description']);
        self::assertSame('https://example.com/images/ogp.png', $preview['imageUrl']);
        self::assertSame('Example Tech', $preview['siteName']);
    }

    public function testRejectsPrivateAndMetadataUrls(): void
    {
        $http = new class () implements HttpClientInterface {
            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                return ['status' => 200, 'body' => '', 'contentType' => 'text/html'];
            }
        };

        $fetcher = new LinkPreviewFetcher(
            httpClient: $http,
            ipResolver: static fn (string $host): array => $host === 'internal.local' ? ['10.0.0.5'] : ['169.254.169.254'],
        );

        foreach ([
            'file:///etc/passwd',
            'http://127.0.0.1:8080/health',
            'http://169.254.169.254/computeMetadata/v1/',
            'http://internal.local/secret',
        ] as $blockedUrl) {
            try {
                $fetcher->fetch($blockedUrl);
                self::fail('Expected InvalidArgumentException for ' . $blockedUrl);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
