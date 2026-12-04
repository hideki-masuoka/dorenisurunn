<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use App\Domain\Theme;
use App\Domain\Topic;
use App\Domain\TopicStatus;
use App\Infrastructure\FirestoreBoardRepository;
use App\Infrastructure\HttpClientInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FirestoreBoardRepositoryTest extends TestCase
{
    public function testCreatesAndFindsThemeViaEmulatorWithoutMetadataToken(): void
    {
        $calls = [];
        $http = new class ($calls) implements HttpClientInterface {
            /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
            public array $calls;

            /** @param list<array{method: string, url: string, headers: array<string, string>, body: ?string}> $calls */
            public function __construct(array &$calls)
            {
                $this->calls = &$calls;
            }

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{}', 'contentType' => 'application/json'];
                }

                if ($method === 'GET' && str_ends_with($url, '/themes/t1')) {
                    return [
                        'status' => 200,
                        'contentType' => 'application/json',
                        'body' => json_encode([
                            'name' => 'projects/demo/databases/(default)/documents/themes/t1',
                            'fields' => [
                                'id' => ['stringValue' => 't1'],
                                'title' => ['stringValue' => '座談会'],
                                'description' => ['stringValue' => '説明'],
                                'createdAt' => ['stringValue' => '2026-12-04T00:00:00Z'],
                            ],
                        ], JSON_THROW_ON_ERROR),
                    ];
                }

                return ['status' => 404, 'body' => '{}', 'contentType' => 'application/json'];
            }
        };

        $repo = new FirestoreBoardRepository(
            projectId: 'demo',
            httpClient: $http,
            emulatorHost: '127.0.0.1:8080',
        );

        $repo->createTheme(new Theme('t1', '座談会', '説明', '2026-12-04T00:00:00Z'));
        $found = $repo->findTheme('t1');

        self::assertNotNull($found);
        self::assertSame('座談会', $found->title);
        self::assertCount(2, $http->calls);
        self::assertSame('http://127.0.0.1:8080/v1/projects/demo/databases/(default)/documents/themes?documentId=t1', $http->calls[0]['url']);
        self::assertArrayNotHasKey('Authorization', $http->calls[0]['headers']);
    }

    public function testIncrementTopicLikesUsesCommitAndMetadataTokenInProduction(): void
    {
        $http = new class () implements HttpClientInterface {
            /** @var list<string> */
            public array $urls = [];

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                $this->urls[] = $method . ' ' . $url;

                if (str_contains($url, 'metadata.google.internal')) {
                    return [
                        'status' => 200,
                        'contentType' => 'application/json',
                        'body' => json_encode(['access_token' => 'gcp-token', 'expires_in' => 3600], JSON_THROW_ON_ERROR),
                    ];
                }

                if ($method === 'POST' && str_ends_with($url, ':commit')) {
                    return ['status' => 200, 'body' => '{"writeResults":[]}', 'contentType' => 'application/json'];
                }

                if ($method === 'GET' && str_ends_with($url, '/themes/t1/topics/top1')) {
                    return [
                        'status' => 200,
                        'contentType' => 'application/json',
                        'body' => json_encode([
                            'fields' => [
                                'id' => ['stringValue' => 'top1'],
                                'themeId' => ['stringValue' => 't1'],
                                'title' => ['stringValue' => '話題1'],
                                'description' => ['stringValue' => ''],
                                'authorName' => ['stringValue' => '匿名'],
                                'authorTokenHash' => ['stringValue' => 'hash'],
                                'status' => ['stringValue' => 'pending'],
                                'likesCount' => ['integerValue' => '5'],
                                'commentsCount' => ['integerValue' => '2'],
                                'createdAt' => ['stringValue' => '2026-12-04T00:00:00Z'],
                            ],
                        ], JSON_THROW_ON_ERROR),
                    ];
                }

                return ['status' => 404, 'body' => '{}', 'contentType' => 'application/json'];
            }
        };

        $repo = new FirestoreBoardRepository(projectId: 'prod-proj', httpClient: $http);
        $updated = $repo->incrementTopicLikes('t1', 'top1');

        self::assertInstanceOf(Topic::class, $updated);
        self::assertSame(5, $updated->likesCount);
        self::assertSame(TopicStatus::Pending, $updated->status);
        self::assertSame('GET http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token', $http->urls[0]);
        self::assertSame('POST https://firestore.googleapis.com/v1/projects/prod-proj/databases/(default)/documents:commit', $http->urls[1]);
    }

    public function testUsesCollectionPrefixAcrossThemeTopicAndCommentOperations(): void
    {
        $requests = [];
        $http = new class ($requests) implements HttpClientInterface {
            /** @var list<array{method: string, url: string, body: ?string}> */
            public array $requests;

            /** @param list<array{method: string, url: string, body: ?string}> $requests */
            public function __construct(array &$requests)
            {
                $this->requests = &$requests;
            }

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                $this->requests[] = ['method' => $method, 'url' => $url, 'body' => $body];

                if ($method === 'GET' && str_ends_with($url, '/dorenisurunn_themes/t1')) {
                    return [
                        'status' => 200,
                        'contentType' => 'application/json',
                        'body' => json_encode([
                            'fields' => [
                                'id' => ['stringValue' => 't1'],
                                'title' => ['stringValue' => 'テーマ'],
                                'description' => ['stringValue' => ''],
                                'createdAt' => ['stringValue' => '2026-12-04T00:00:00Z'],
                            ],
                        ], JSON_THROW_ON_ERROR),
                    ];
                }

                return ['status' => 200, 'body' => '{}', 'contentType' => 'application/json'];
            }
        };

        $repo = new FirestoreBoardRepository(
            projectId: 'demo',
            httpClient: $http,
            emulatorHost: '127.0.0.1:8080',
            collectionPrefix: 'dorenisurunn_',
        );

        $repo->createTheme(new Theme('t1', 'テーマ', '', '2026-12-04T00:00:00Z'));
        $repo->findTheme('t1');
        $repo->createTopic(new Topic(
            id: 'top1',
            themeId: 't1',
            title: '話題',
            description: '',
            authorName: '匿名',
            authorTokenHash: 'hash',
            status: TopicStatus::Pending,
            likesCount: 0,
            commentsCount: 0,
            createdAt: '2026-12-04T00:00:00Z',
        ));
        $repo->incrementTopicLikes('t1', 'top1');

        self::assertSame(
            'http://127.0.0.1:8080/v1/projects/demo/databases/(default)/documents/dorenisurunn_themes?documentId=t1',
            $requests[0]['url'],
        );
        self::assertSame(
            'http://127.0.0.1:8080/v1/projects/demo/databases/(default)/documents/dorenisurunn_themes/t1',
            $requests[1]['url'],
        );
        self::assertSame(
            'http://127.0.0.1:8080/v1/projects/demo/databases/(default)/documents/dorenisurunn_themes/t1/topics?documentId=top1',
            $requests[2]['url'],
        );
        /** @var array{writes: list<array{transform: array{document: string}}>} $commitBody */
        $commitBody = json_decode((string) $requests[3]['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            'projects/demo/databases/(default)/documents/dorenisurunn_themes/t1/topics/top1',
            $commitBody['writes'][0]['transform']['document'],
        );
    }

    public function testCreateDocumentExceptionIncludesStatusAndResponseBody(): void
    {
        $http = new class () implements HttpClientInterface {
            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                return [
                    'status' => 403,
                    'contentType' => 'application/json',
                    'body' => '{"error":{"code":403,"message":"Missing or insufficient permissions.","status":"PERMISSION_DENIED"}}',
                ];
            }
        };

        $repo = new FirestoreBoardRepository(
            projectId: 'demo',
            httpClient: $http,
            emulatorHost: '127.0.0.1:8080',
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('status=403');
        $this->expectExceptionMessage('PERMISSION_DENIED');

        $repo->createTheme(new Theme('t1', 'テーマ', '', '2026-12-04T00:00:00Z'));
    }
}
