<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;

final class LinkPreviewFetcher
{
    private const int MAX_HTML_BYTES = 524288; // 512 KB

    /**
     * @param (Closure(string): list<string>)|null $ipResolver
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?Closure $ipResolver = null,
    ) {}

    /**
     * 外部 URL から OGP メタデータを安全に取得する。
     *
     * @return array{
     *     url: string,
     *     title: string,
     *     description: string,
     *     imageUrl: ?string,
     *     siteName: string
     * }
     */
    public function fetch(string $rawUrl): array
    {
        $url = trim($rawUrl);
        $parts = $this->assertSafeUrl($url);
        $fallbackTitle = $parts['host'];

        $response = $this->httpClient->request(
            method: 'GET',
            url: $url,
            headers: [
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'User-Agent' => 'dorenisurunn-link-preview/1.0',
            ],
            timeoutSeconds: 4,
        );

        if ($response === null || $response['status'] < 200 || $response['status'] >= 400) {
            return $this->fallback($url, $fallbackTitle);
        }

        $contentType = strtolower($response['contentType'] ?? '');
        if ($contentType !== '' && !str_contains($contentType, 'html')) {
            return $this->fallback($url, $fallbackTitle);
        }

        $html = substr($response['body'], 0, self::MAX_HTML_BYTES);
        if (trim($html) === '') {
            return $this->fallback($url, $fallbackTitle);
        }

        return $this->parseHtml($url, $parts, $html);
    }

    /**
     * @return array{scheme: string, host: string}
     */
    private function assertSafeUrl(string $url): array
    {
        if ($url === '' || strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('有効な URL を指定してください。');
        }

        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            throw new InvalidArgumentException('URL の解析に失敗しました。');
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException('http または https の URL のみ対応しています。');
        }

        if (isset($parsed['user']) || isset($parsed['pass'])) {
            throw new InvalidArgumentException('認証情報を含む URL は許可されていません。');
        }

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new InvalidArgumentException('内部ホストへのアクセスは許可されていません。');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : $this->resolveHostIps($host);

        if ($ips === []) {
            throw new InvalidArgumentException('ホスト名の解決に失敗しました。');
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new InvalidArgumentException('プライベートネットワークへのアクセスは許可されていません。');
            }
        }

        return ['scheme' => $scheme, 'host' => $host];
    }

    /**
     * @return list<string>
     */
    private function resolveHostIps(string $host): array
    {
        if ($this->ipResolver !== null) {
            return ($this->ipResolver)($host);
        }

        $resolved = gethostbynamel($host);
        return is_array($resolved) ? $resolved : [];
    }

    /**
     * @param array{scheme: string, host: string} $parts
     * @return array{url: string, title: string, description: string, imageUrl: ?string, siteName: string}
     */
    private function parseHtml(string $url, array $parts, string $html): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new DOMXPath($dom);

        $ogTitle = $this->metaContent($xpath, 'property', 'og:title')
            ?? $this->metaContent($xpath, 'name', 'twitter:title')
            ?? $this->titleTag($xpath)
            ?? $parts['host'];

        $ogDesc = $this->metaContent($xpath, 'property', 'og:description')
            ?? $this->metaContent($xpath, 'name', 'description')
            ?? $this->metaContent($xpath, 'name', 'twitter:description')
            ?? '';

        $rawImage = $this->metaContent($xpath, 'property', 'og:image')
            ?? $this->metaContent($xpath, 'name', 'twitter:image');

        $siteName = $this->metaContent($xpath, 'property', 'og:site_name') ?? $parts['host'];

        return [
            'url' => $url,
            'title' => $this->truncate($ogTitle, 140),
            'description' => $this->truncate($ogDesc, 240),
            'imageUrl' => $this->resolveImageUrl($rawImage, $parts),
            'siteName' => $this->truncate($siteName, 80),
        ];
    }

    private function metaContent(DOMXPath $xpath, string $attr, string $value): ?string
    {
        $nodes = $xpath->query(sprintf('//meta[@%s="%s"]/@content', $attr, $value));
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $text = trim((string) $nodes->item(0)?->nodeValue);
        return $text !== '' ? $text : null;
    }

    private function titleTag(DOMXPath $xpath): ?string
    {
        $nodes = $xpath->query('//title');
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $node = $nodes->item(0);
        if (!$node instanceof DOMElement) {
            return null;
        }

        $text = trim($node->textContent);
        return $text !== '' ? $text : null;
    }

    /**
     * @param array{scheme: string, host: string} $parts
     */
    private function resolveImageUrl(?string $rawImage, array $parts): ?string
    {
        if ($rawImage === null || trim($rawImage) === '') {
            return null;
        }

        $trimmed = trim($rawImage);
        if (str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'http://')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, '//')) {
            return $parts['scheme'] . ':' . $trimmed;
        }

        if (str_starts_with($trimmed, '/')) {
            return $parts['scheme'] . '://' . $parts['host'] . $trimmed;
        }

        return null;
    }

    /**
     * @return array{url: string, title: string, description: string, imageUrl: ?string, siteName: string}
     */
    private function fallback(string $url, string $host): array
    {
        return [
            'url' => $url,
            'title' => $host,
            'description' => '',
            'imageUrl' => null,
            'siteName' => $host,
        ];
    }

    private function truncate(string $text, int $maxLength): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if (mb_strlen($normalized, 'UTF-8') <= $maxLength) {
            return $normalized;
        }

        return mb_substr($normalized, 0, $maxLength - 1, 'UTF-8') . '…';
    }
}
