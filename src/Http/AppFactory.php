<?php

declare(strict_types=1);

namespace App\Http;

use App\Application\BoardService;
use App\Application\ResourceNotFoundException;
use App\Domain\BoardRepositoryInterface;
use App\Infrastructure\CurlHttpClient;
use App\Infrastructure\FirestoreBoardRepository;
use App\Infrastructure\JsonFileBoardRepository;
use App\Infrastructure\LinkPreviewFetcher;
use App\Infrastructure\ViteAssetResolver;
use flight\Engine;
use InvalidArgumentException;
use JsonException;

final class AppFactory
{
    public static function create(
        string $rootDir,
        ?string $devServerUrl = null,
        ?BoardRepositoryInterface $repository = null,
        ?LinkPreviewFetcher $linkPreviewFetcher = null,
    ): Engine {
        $app = new Engine();
        $app->set('flight.views.path', $rootDir . '/views');
        $app->set('flight.log_errors', true);

        $boardRepo = $repository ?? self::createRepository($rootDir);
        $service = new BoardService($boardRepo);
        $previewFetcher = $linkPreviewFetcher ?? new LinkPreviewFetcher(new CurlHttpClient());

        $resolvedDevServer = $devServerUrl ?? self::resolveEnv('VITE_DEV_SERVER_URL');
        $assetResolver = new ViteAssetResolver(
            manifestPath: $rootDir . '/public/assets/.vite/manifest.json',
            entryPoint: 'frontend/src/main.ts',
            devServerUrl: $resolvedDevServer,
        );

        $app->route('GET /health', static function () use ($app): void {
            $app->response()->header('Cache-Control', 'no-store');
            $app->json(['status' => 'ok']);
        });

        $app->route('GET /api/link-preview', static function () use ($app, $previewFetcher): void {
            $rawUrl = $app->request()->query['url'] ?? '';
            $targetUrl = is_string($rawUrl) ? $rawUrl : '';

            try {
                $preview = $previewFetcher->fetch($targetUrl);
            } catch (InvalidArgumentException $e) {
                self::jsonError($app, 400, $e->getMessage());
                return;
            }

            $response = $app->response();
            $response->header('Cache-Control', 'public, max-age=3600');
            $response->header('X-Content-Type-Options', 'nosniff');
            $app->json(['preview' => $preview], 200);
        });

        // HTML Pages
        $app->route('GET /', static function () use ($app, $assetResolver): void {
            self::renderPage($app, $assetResolver, [
                'page' => 'home',
            ], 'dorenisurunn — どれにするん？', '複数の話題を一覧表示し、ピックアップしながら皆で話すためのWebツール');
        });

        $app->route('GET /themes/@themeId', static function (string $themeId) use ($app, $service, $assetResolver): void {
            $board = $service->getThemeBoard($themeId);
            if ($board === null) {
                $app->response()->status(404);
                self::renderPage($app, $assetResolver, [
                    'page' => 'not_found',
                    'message' => '指定されたテーマが見つかりませんでした。',
                ], 'テーマが見つかりません — dorenisurunn', '指定されたテーマが見つかりませんでした。');
                return;
            }

            $desc = $board['theme']['description'] !== ''
                ? $board['theme']['description']
                : '話題を一覧表示してイイネやコメントで盛り上がろう';

            self::renderPage($app, $assetResolver, [
                'page' => 'theme',
                'theme' => $board['theme'],
                'topics' => $board['topics'],
            ], $board['theme']['title'] . ' — dorenisurunn', $desc);
        });

        $app->route('GET /themes/@themeId/topics/@topicId', static function (string $themeId, string $topicId) use ($app, $service, $assetResolver): void {
            $detail = $service->getTopicDetail($themeId, $topicId);
            if ($detail === null) {
                $app->response()->status(404);
                self::renderPage($app, $assetResolver, [
                    'page' => 'not_found',
                    'message' => '指定された話題が見つかりませんでした。',
                ], '話題が見つかりません — dorenisurunn', '指定された話題が見つかりませんでした。');
                return;
            }

            $desc = $detail['topic']['description'] !== ''
                ? $detail['topic']['description']
                : $detail['theme']['title'] . ' の話題詳細';

            self::renderPage($app, $assetResolver, [
                'page' => 'topic',
                'theme' => $detail['theme'],
                'topic' => $detail['topic'],
                'comments' => $detail['comments'],
            ], $detail['topic']['title'] . ' — ' . $detail['theme']['title'], $desc);
        });

        // JSON API
        $app->route('POST /api/themes', static function () use ($app, $service): void {
            $body = self::readJsonBody($app);

            try {
                $theme = $service->createTheme(
                    title: self::stringParam($body, 'title'),
                    description: self::stringParam($body, 'description'),
                );
            } catch (InvalidArgumentException $e) {
                self::jsonError($app, 400, $e->getMessage());
                return;
            }

            self::jsonSuccess($app, ['theme' => $theme->toArray()], 201);
        });

        $app->route('GET /api/themes/@themeId', static function (string $themeId) use ($app, $service): void {
            $token = self::resolveAuthorToken($app);
            $board = $service->getThemeBoard($themeId, $token);
            if ($board === null) {
                self::jsonError($app, 404, 'テーマが見つかりません。');
                return;
            }

            self::jsonSuccess($app, $board);
        });

        $app->route('POST /api/themes/@themeId/topics', static function (string $themeId) use ($app, $service): void {
            $body = self::readJsonBody($app);
            $token = self::resolveAuthorToken($app, $body) ?? '';

            try {
                $topic = $service->createTopic(
                    themeId: $themeId,
                    title: self::stringParam($body, 'title'),
                    description: self::stringParam($body, 'description'),
                    authorName: self::stringParam($body, 'authorName'),
                    authorToken: $token,
                    imageDataUrl: self::optionalStringParam($body, 'imageDataUrl'),
                );
            } catch (ResourceNotFoundException $e) {
                self::jsonError($app, 404, $e->getMessage());
                return;
            } catch (InvalidArgumentException $e) {
                self::jsonError($app, 400, $e->getMessage());
                return;
            }

            self::jsonSuccess($app, ['topic' => $topic->toPublicArray($token)], 201);
        });

        $app->route('GET /api/themes/@themeId/topics/@topicId/image', static function (string $themeId, string $topicId) use ($app, $service): void {
            $image = $service->getTopicImage($themeId, $topicId);
            if ($image === null) {
                self::jsonError($app, 404, '画像が見つかりません。');
                return;
            }

            $response = $app->response();
            $response->header('Content-Type', $image['mimeType']);
            $response->header('Cache-Control', 'public, max-age=86400');
            $response->header('X-Content-Type-Options', 'nosniff');
            $response->write($image['binary']);
        });

        $app->route('POST /api/themes/@themeId/topics/@topicId/likes', static function (string $themeId, string $topicId) use ($app, $service): void {
            $topic = $service->likeTopic($themeId, $topicId);
            if ($topic === null) {
                self::jsonError($app, 404, '話題が見つかりません。');
                return;
            }

            $token = self::resolveAuthorToken($app);
            self::jsonSuccess($app, ['topic' => $topic->toPublicArray($token)]);
        });

        $app->route('PATCH /api/themes/@themeId/topics/@topicId/status', static function (string $themeId, string $topicId) use ($app, $service): void {
            $body = self::readJsonBody($app);

            try {
                $topic = $service->changeTopicStatus(
                    themeId: $themeId,
                    topicId: $topicId,
                    statusRaw: self::stringParam($body, 'status'),
                );
            } catch (InvalidArgumentException $e) {
                self::jsonError($app, 400, $e->getMessage());
                return;
            }

            if ($topic === null) {
                self::jsonError($app, 404, '話題が見つかりません。');
                return;
            }

            $token = self::resolveAuthorToken($app, $body);
            self::jsonSuccess($app, ['topic' => $topic->toPublicArray($token)]);
        });

        $app->route('DELETE /api/themes/@themeId/topics/@topicId', static function (string $themeId, string $topicId) use ($app, $service): void {
            $token = self::resolveAuthorToken($app);
            $result = $service->deleteTopic($themeId, $topicId, $token);
            self::handleDeleteResult($app, $result, '話題が見つかりません。');
        });

        $app->route('PATCH /api/themes/@themeId/topics/@topicId', static function (string $themeId, string $topicId) use ($app, $service): void {
            $body = self::readJsonBody($app);
            $token = self::resolveAuthorToken($app, $body);

            try {
                $result = $service->updateTopic(
                    themeId: $themeId,
                    topicId: $topicId,
                    title: self::stringParam($body, 'title'),
                    description: self::stringParam($body, 'description'),
                    imageAction: self::stringParam($body, 'imageAction'),
                    imageDataUrl: self::optionalStringParam($body, 'imageDataUrl'),
                    authorToken: $token,
                );
            } catch (InvalidArgumentException $e) {
                self::jsonError($app, 400, $e->getMessage());
                return;
            }

            if ($result['status'] === 'forbidden') {
                self::jsonError($app, 403, '自分の投稿のみ編集できます。');
                return;
            }

            if ($result['status'] === 'not_found' || $result['topic'] === null) {
                self::jsonError($app, 404, '話題が見つかりません。');
                return;
            }

            self::jsonSuccess($app, ['topic' => $result['topic']->toPublicArray($token)]);
        });

        $app->route('GET /api/themes/@themeId/topics/@topicId', static function (string $themeId, string $topicId) use ($app, $service): void {
            $token = self::resolveAuthorToken($app);
            $detail = $service->getTopicDetail($themeId, $topicId, $token);
            if ($detail === null) {
                self::jsonError($app, 404, '話題が見つかりません。');
                return;
            }

            self::jsonSuccess($app, $detail);
        });

        $app->route('POST /api/themes/@themeId/topics/@topicId/comments', static function (string $themeId, string $topicId) use ($app, $service): void {
            $body = self::readJsonBody($app);
            $token = self::resolveAuthorToken($app, $body) ?? '';

            try {
                $comment = $service->createComment(
                    themeId: $themeId,
                    topicId: $topicId,
                    body: self::stringParam($body, 'body'),
                    authorName: self::stringParam($body, 'authorName'),
                    authorToken: $token,
                );
            } catch (ResourceNotFoundException $e) {
                self::jsonError($app, 404, $e->getMessage());
                return;
            } catch (InvalidArgumentException $e) {
                self::jsonError($app, 400, $e->getMessage());
                return;
            }

            self::jsonSuccess($app, ['comment' => $comment->toPublicArray($token)], 201);
        });

        $app->route('DELETE /api/themes/@themeId/topics/@topicId/comments/@commentId', static function (string $themeId, string $topicId, string $commentId) use ($app, $service): void {
            $token = self::resolveAuthorToken($app);
            $result = $service->deleteComment($themeId, $topicId, $commentId, $token);
            self::handleDeleteResult($app, $result, 'コメントが見つかりません。');
        });

        return $app;
    }

    private static function createRepository(string $rootDir): BoardRepositoryInterface
    {
        $projectId = self::resolveEnv('FIRESTORE_PROJECT_ID');
        if ($projectId !== null) {
            return new FirestoreBoardRepository(
                projectId: $projectId,
                httpClient: new CurlHttpClient(),
                emulatorHost: self::resolveEnv('FIRESTORE_EMULATOR_HOST'),
                collectionPrefix: self::resolveEnv('FIRESTORE_COLLECTION_PREFIX') ?? '',
            );
        }

        $dataDir = self::resolveEnv('DATA_DIR') ?? ($rootDir . '/data');
        return new JsonFileBoardRepository(rtrim($dataDir, '/') . '/board.json');
    }

    /**
     * @param array<string, mixed> $initialData
     */
    private static function renderPage(
        Engine $app,
        ViteAssetResolver $assetResolver,
        array $initialData,
        string $title,
        string $description,
    ): void {
        $initialDataJson = json_encode(
            $initialData,
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT,
        );

        $response = $app->response();
        $response->header('Cache-Control', 'no-store');
        $response->header('X-Content-Type-Options', 'nosniff');
        $response->header('X-Frame-Options', 'DENY');
        $response->header('Referrer-Policy', 'strict-origin-when-cross-origin');

        $app->render('app', [
            'pageTitle' => $title,
            'pageDescription' => $description,
            'initialDataJson' => $initialDataJson,
            'viteAssetTags' => $assetResolver->renderTags(),
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function jsonSuccess(Engine $app, array $payload, int $status = 200): void
    {
        $response = $app->response();
        $response->header('Cache-Control', 'no-store');
        $response->header('X-Content-Type-Options', 'nosniff');
        $app->json($payload, $status);
    }

    private static function jsonError(Engine $app, int $status, string $message): void
    {
        $response = $app->response();
        $response->header('Cache-Control', 'no-store');
        $response->header('X-Content-Type-Options', 'nosniff');
        $app->json(['error' => $message], $status);
    }

    /**
     * @param 'deleted'|'not_found'|'forbidden' $result
     */
    private static function handleDeleteResult(Engine $app, string $result, string $notFoundMessage): void
    {
        if ($result === 'forbidden') {
            self::jsonError($app, 403, '自分の投稿のみ削除できます。');
            return;
        }

        if ($result === 'not_found') {
            self::jsonError($app, 404, $notFoundMessage);
            return;
        }

        self::jsonSuccess($app, ['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function readJsonBody(Engine $app): array
    {
        $data = $app->request()->data->getData();
        if ($data !== []) {
            return $data;
        }

        $raw = $app->request()->getBody();
        if (trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            /** @var array<string, mixed> */
            return is_array($decoded) ? $decoded : [];
        } catch (JsonException) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function stringParam(array $body, string $key): string
    {
        $val = $body[$key] ?? '';
        return is_string($val) ? $val : '';
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function optionalStringParam(array $body, string $key): ?string
    {
        $val = $body[$key] ?? null;
        return is_string($val) && $val !== '' ? $val : null;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function resolveAuthorToken(Engine $app, array $body = []): ?string
    {
        $header = $app->request()->getHeader('X-Author-Token');
        if ($header !== '') {
            return $header;
        }

        $serverHeader = $_SERVER['HTTP_X_AUTHOR_TOKEN'] ?? null;
        if (is_string($serverHeader) && $serverHeader !== '') {
            return $serverHeader;
        }

        $bodyToken = $body['authorToken'] ?? null;
        return is_string($bodyToken) && $bodyToken !== '' ? $bodyToken : null;
    }

    private static function resolveEnv(string $name): ?string
    {
        $value = getenv($name);
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $envVal = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        return is_string($envVal) && $envVal !== '' ? $envVal : null;
    }
}
