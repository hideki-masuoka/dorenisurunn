<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Http\AppFactory;
use App\Infrastructure\HttpClientInterface;
use App\Infrastructure\JsonFileBoardRepository;
use App\Infrastructure\LinkPreviewFetcher;
use flight\Engine;
use PHPUnit\Framework\TestCase;

final class AppRoutesTest extends TestCase
{
    private string $tempFile;

    protected function setUp(): void
    {
        $this->tempFile = sys_get_temp_dir() . '/dorenisurunn-http-' . bin2hex(random_bytes(4)) . '.json';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempFile)) {
            unlink($this->tempFile);
        }
        unset($_SERVER['HTTP_X_AUTHOR_TOKEN']);
    }

    public function testHealthRouteReturnsOkJson(): void
    {
        $app = $this->createApp();
        $body = $this->dispatch($app, 'GET', '/health');

        $decoded = json_decode($body, true);
        self::assertIsArray($decoded);
        self::assertSame('ok', $decoded['status'] ?? null);
    }

    public function testEnablesFlightErrorLogging(): void
    {
        $app = $this->createApp();
        self::assertTrue($app->get('flight.log_errors'));
    }

    public function testHomeRouteRendersHtmlWithInitialData(): void
    {
        $app = $this->createApp();
        $body = $this->dispatch($app, 'GET', '/');

        self::assertStringContainsString('<title>dorenisurunn', $body);
        self::assertStringContainsString('id="initial-data"', $body);
        self::assertStringContainsString('"page":"home"', $body);
        self::assertStringContainsString('<div id="app"></div>', $body);
    }

    public function testThemeTopicAndCommentApiLifecycle(): void
    {
        // 1. テーマ作成
        $createThemeRes = json_decode(
            $this->dispatch($this->createApp(), 'POST', '/api/themes', [
                'title' => 'LTテーマ相談',
                'description' => '話したいことを募集中',
            ]),
            true,
        );
        self::assertIsArray($createThemeRes);
        $themeId = $createThemeRes['theme']['id'] ?? null;
        self::assertIsString($themeId);

        // 2. テーマHTMLページ確認
        $themeHtml = $this->dispatch($this->createApp(), 'GET', '/themes/' . $themeId);
        self::assertStringContainsString('LTテーマ相談', $themeHtml);
        self::assertStringContainsString('"page":"theme"', $themeHtml);

        // 3. 話題投稿（画像付き）
        $_SERVER['HTTP_X_AUTHOR_TOKEN'] = 'owner-1';
        $rawImage = 'png-binary-content';
        $createTopicRes = json_decode(
            $this->dispatch($this->createApp(), 'POST', '/api/themes/' . $themeId . '/topics', [
                'title' => 'PHP 8.6 どう使う？',
                'description' => '新機能について',
                'authorName' => 'けんじ',
                'imageDataUrl' => 'data:image/png;base64,' . base64_encode($rawImage),
            ]),
            true,
        );
        self::assertIsArray($createTopicRes);
        $topicId = $createTopicRes['topic']['id'] ?? null;
        self::assertIsString($topicId);
        self::assertTrue($createTopicRes['topic']['isOwner']);
        $imageUrl = $createTopicRes['topic']['imageUrl'] ?? null;
        self::assertIsString($imageUrl);
        self::assertStringStartsWith('/api/themes/' . $themeId . '/topics/' . $topicId . '/image?v=', $imageUrl);

        // 3.5 画像配信エンドポイント確認
        $imageBody = $this->dispatch($this->createApp(), 'GET', '/api/themes/' . $themeId . '/topics/' . $topicId . '/image');
        self::assertSame($rawImage, $imageBody);

        // 4. イイネ（拍手型）
        $likeRes = json_decode(
            $this->dispatch($this->createApp(), 'POST', '/api/themes/' . $themeId . '/topics/' . $topicId . '/likes'),
            true,
        );
        self::assertIsArray($likeRes);
        self::assertSame(1, $likeRes['topic']['likesCount'] ?? null);

        // 5. ステータス変更
        $statusRes = json_decode(
            $this->dispatch($this->createApp(), 'PATCH', '/api/themes/' . $themeId . '/topics/' . $topicId . '/status', [
                'status' => 'discussing',
            ]),
            true,
        );
        self::assertIsArray($statusRes);
        self::assertSame('discussing', $statusRes['topic']['status'] ?? null);

        // 5.5 話題編集（他人は403、本人は200）
        $_SERVER['HTTP_X_AUTHOR_TOKEN'] = 'other-user';
        $forbiddenEditApp = $this->createApp();
        $this->dispatch($forbiddenEditApp, 'PATCH', '/api/themes/' . $themeId . '/topics/' . $topicId, [
            'title' => '勝手に編集',
            'description' => '',
            'imageAction' => 'keep',
        ]);
        self::assertSame(403, $forbiddenEditApp->response()->status());

        $_SERVER['HTTP_X_AUTHOR_TOKEN'] = 'owner-1';
        $editApp = $this->createApp();
        $editRes = json_decode(
            $this->dispatch($editApp, 'PATCH', '/api/themes/' . $themeId . '/topics/' . $topicId, [
                'title' => 'PHP 8.6 どう使う？（編集済み）',
                'description' => '更新したメモ',
                'imageAction' => 'remove',
            ]),
            true,
        );
        self::assertSame(200, $editApp->response()->status());
        self::assertSame('PHP 8.6 どう使う？（編集済み）', $editRes['topic']['title'] ?? null);
        self::assertNull($editRes['topic']['imageUrl'] ?? null);

        // 6. コメント投稿 & 詳細ページHTML
        $commentRes = json_decode(
            $this->dispatch($this->createApp(), 'POST', '/api/themes/' . $themeId . '/topics/' . $topicId . '/comments', [
                'body' => 'パイプ演算子が気になります',
                'authorName' => 'あや',
            ]),
            true,
        );
        self::assertIsArray($commentRes);
        $commentId = $commentRes['comment']['id'] ?? null;
        self::assertIsString($commentId);

        $detailHtml = $this->dispatch($this->createApp(), 'GET', '/themes/' . $themeId . '/topics/' . $topicId);
        self::assertStringContainsString('PHP 8.6 どう使う？', $detailHtml);
        self::assertStringContainsString('"page":"topic"', $detailHtml);

        // 7. 他人のトークンでは削除不可 (403)
        $_SERVER['HTTP_X_AUTHOR_TOKEN'] = 'other-user';
        $forbiddenApp = $this->createApp();
        $this->dispatch($forbiddenApp, 'DELETE', '/api/themes/' . $themeId . '/topics/' . $topicId);
        self::assertSame(403, $forbiddenApp->response()->status());

        // 8. 本人のトークンなら削除可能 (200)
        $_SERVER['HTTP_X_AUTHOR_TOKEN'] = 'owner-1';
        $deleteApp = $this->createApp();
        $deleteRes = json_decode(
            $this->dispatch($deleteApp, 'DELETE', '/api/themes/' . $themeId . '/topics/' . $topicId),
            true,
        );
        self::assertSame(200, $deleteApp->response()->status());
        self::assertTrue($deleteRes['ok'] ?? false);
    }

    public function testLinkPreviewRouteReturnsOgpAndBlocksUnsafeUrls(): void
    {
        $http = new class () implements HttpClientInterface {
            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 5): array
            {
                return [
                    'status' => 200,
                    'contentType' => 'text/html',
                    'body' => '<html><head><meta property="og:title" content="Example Title" /></head></html>',
                ];
            }
        };
        $fetcher = new LinkPreviewFetcher($http, static fn (string $host): array => ['93.184.216.34']);

        $app = AppFactory::create(
            rootDir: dirname(__DIR__, 2),
            devServerUrl: 'http://127.0.0.1:5173',
            repository: new JsonFileBoardRepository($this->tempFile),
            linkPreviewFetcher: $fetcher,
        );
        $app->set('flight.handle_errors', false);
        $app->request()->query->setData(['url' => 'https://example.com/post']);
        $body = $this->dispatch($app, 'GET', '/api/link-preview');
        $decoded = json_decode($body, true);

        self::assertSame(200, $app->response()->status());
        self::assertSame('Example Title', $decoded['preview']['title'] ?? null);

        $badApp = AppFactory::create(
            rootDir: dirname(__DIR__, 2),
            devServerUrl: 'http://127.0.0.1:5173',
            repository: new JsonFileBoardRepository($this->tempFile),
            linkPreviewFetcher: $fetcher,
        );
        $badApp->set('flight.handle_errors', false);
        $badApp->request()->query->setData(['url' => 'http://127.0.0.1/internal']);
        $this->dispatch($badApp, 'GET', '/api/link-preview');
        self::assertSame(400, $badApp->response()->status());
    }

    private function createApp(): Engine
    {
        $app = AppFactory::create(
            rootDir: dirname(__DIR__, 2),
            devServerUrl: 'http://127.0.0.1:5173',
            repository: new JsonFileBoardRepository($this->tempFile),
        );
        $app->set('flight.handle_errors', false);

        return $app;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function dispatch(Engine $app, string $method, string $url, array $body = []): string
    {
        $app->request()->url = $url;
        $app->request()->method = $method;
        $app->request()->data->setData($body);

        ob_start();
        $app->start();
        return (string) ob_get_clean();
    }
}
