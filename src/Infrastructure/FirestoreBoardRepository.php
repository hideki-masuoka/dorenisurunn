<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\BoardRepositoryInterface;
use App\Domain\Comment;
use App\Domain\Theme;
use App\Domain\Topic;
use App\Domain\TopicStatus;
use RuntimeException;

/**
 * Cloud Firestore REST API v1 を利用した永続化リポジトリ。
 */
final class FirestoreBoardRepository implements BoardRepositoryInterface
{
    private const string METADATA_TOKEN_URL = 'http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token';

    private ?string $cachedAccessToken = null;
    private int $tokenExpiresAt = 0;

    public function __construct(
        private readonly string $projectId,
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $emulatorHost = null,
        private readonly string $collectionPrefix = '',
    ) {}

    public function createTheme(Theme $theme): void
    {
        $fields = [
            'id' => ['stringValue' => $theme->id],
            'title' => ['stringValue' => $theme->title],
            'description' => ['stringValue' => $theme->description],
            'createdAt' => ['stringValue' => $theme->createdAt],
        ];

        $this->createDocument($this->themesCollection(), $theme->id, $fields);
    }

    public function findTheme(string $themeId): ?Theme
    {
        $doc = $this->getDocument($this->themePath($themeId));
        if ($doc === null) {
            return null;
        }

        $fields = $doc['fields'] ?? null;
        if (!is_array($fields)) {
            return null;
        }

        return new Theme(
            id: $this->strField($fields, 'id', $themeId),
            title: $this->strField($fields, 'title'),
            description: $this->strField($fields, 'description'),
            createdAt: $this->strField($fields, 'createdAt'),
        );
    }

    public function listTopicsByTheme(string $themeId): array
    {
        $docs = $this->listDocuments($this->topicsCollection($themeId));
        $topics = [];
        foreach ($docs as $doc) {
            $topic = $this->hydrateTopic($doc, $themeId);
            if ($topic !== null) {
                $topics[] = $topic;
            }
        }

        usort($topics, static fn (Topic $a, Topic $b): int => strcmp($b->createdAt, $a->createdAt));

        return $topics;
    }

    public function findTopic(string $themeId, string $topicId): ?Topic
    {
        $doc = $this->getDocument($this->topicPath($themeId, $topicId));
        if ($doc === null) {
            return null;
        }

        return $this->hydrateTopic($doc, $themeId);
    }

    public function createTopic(Topic $topic): void
    {
        $fields = [
            'id' => ['stringValue' => $topic->id],
            'themeId' => ['stringValue' => $topic->themeId],
            'title' => ['stringValue' => $topic->title],
            'description' => ['stringValue' => $topic->description],
            'authorName' => ['stringValue' => $topic->authorName],
            'authorTokenHash' => ['stringValue' => $topic->authorTokenHash],
            'status' => ['stringValue' => $topic->status->value],
            'likesCount' => ['integerValue' => (string) $topic->likesCount],
            'commentsCount' => ['integerValue' => (string) $topic->commentsCount],
            'createdAt' => ['stringValue' => $topic->createdAt],
        ];
        if ($topic->imageDataUrl !== null && $topic->imageDataUrl !== '') {
            $fields['imageDataUrl'] = ['stringValue' => $topic->imageDataUrl];
        }

        $this->createDocument($this->topicsCollection($topic->themeId), $topic->id, $fields);
    }

    public function incrementTopicLikes(string $themeId, string $topicId): ?Topic
    {
        $docName = $this->documentResourceName($this->topicPath($themeId, $topicId));
        $ok = $this->commitWrites([
            [
                'transform' => [
                    'document' => $docName,
                    'fieldTransforms' => [
                        ['fieldPath' => 'likesCount', 'increment' => ['integerValue' => '1']],
                    ],
                ],
                'currentDocument' => ['exists' => true],
            ],
        ]);

        if (!$ok) {
            return null;
        }

        return $this->findTopic($themeId, $topicId);
    }

    public function updateTopicStatus(string $themeId, string $topicId, TopicStatus $status): ?Topic
    {
        $path = $this->topicPath($themeId, $topicId) . '?updateMask.fieldPaths=status';
        $response = $this->authorizedRequest('PATCH', $this->baseUrl() . '/' . $path, [
            'fields' => [
                'status' => ['stringValue' => $status->value],
            ],
        ]);

        if ($response === null || $response['status'] === 404 || $response['status'] >= 400) {
            return null;
        }

        $decoded = $this->decodeJson($response['body']);
        return $decoded !== null ? $this->hydrateTopic($decoded, $themeId) : null;
    }

    public function updateTopicContent(
        string $themeId,
        string $topicId,
        string $title,
        string $description,
        ?string $imageDataUrl,
    ): ?Topic {
        $path = $this->topicPath($themeId, $topicId)
            . '?updateMask.fieldPaths=title&updateMask.fieldPaths=description&updateMask.fieldPaths=imageDataUrl';
        $response = $this->authorizedRequest('PATCH', $this->baseUrl() . '/' . $path, [
            'fields' => [
                'title' => ['stringValue' => $title],
                'description' => ['stringValue' => $description],
                'imageDataUrl' => ['stringValue' => $imageDataUrl ?? ''],
            ],
        ]);

        if ($response === null || $response['status'] === 404 || $response['status'] >= 400) {
            return null;
        }

        $decoded = $this->decodeJson($response['body']);
        return $decoded !== null ? $this->hydrateTopic($decoded, $themeId) : null;
    }

    public function deleteTopic(string $themeId, string $topicId): bool
    {
        $existing = $this->findTopic($themeId, $topicId);
        if ($existing === null) {
            return false;
        }

        foreach ($this->listCommentsByTopic($themeId, $topicId) as $comment) {
            $this->deleteDocument($this->commentPath($themeId, $topicId, $comment->id));
        }

        return $this->deleteDocument($this->topicPath($themeId, $topicId));
    }

    public function listCommentsByTopic(string $themeId, string $topicId): array
    {
        $docs = $this->listDocuments($this->commentsCollection($themeId, $topicId));
        $comments = [];
        foreach ($docs as $doc) {
            $comment = $this->hydrateComment($doc, $themeId, $topicId);
            if ($comment !== null) {
                $comments[] = $comment;
            }
        }

        usort($comments, static fn (Comment $a, Comment $b): int => strcmp($a->createdAt, $b->createdAt));

        return $comments;
    }

    public function findComment(string $themeId, string $topicId, string $commentId): ?Comment
    {
        $doc = $this->getDocument($this->commentPath($themeId, $topicId, $commentId));
        if ($doc === null) {
            return null;
        }

        return $this->hydrateComment($doc, $themeId, $topicId);
    }

    public function createComment(Comment $comment): void
    {
        $collection = $this->commentsCollection($comment->themeId, $comment->topicId);
        $this->createDocument($collection, $comment->id, [
            'id' => ['stringValue' => $comment->id],
            'themeId' => ['stringValue' => $comment->themeId],
            'topicId' => ['stringValue' => $comment->topicId],
            'body' => ['stringValue' => $comment->body],
            'authorName' => ['stringValue' => $comment->authorName],
            'authorTokenHash' => ['stringValue' => $comment->authorTokenHash],
            'createdAt' => ['stringValue' => $comment->createdAt],
        ]);

        $topicDocName = $this->documentResourceName($this->topicPath($comment->themeId, $comment->topicId));
        $this->commitWrites([
            [
                'transform' => [
                    'document' => $topicDocName,
                    'fieldTransforms' => [
                        ['fieldPath' => 'commentsCount', 'increment' => ['integerValue' => '1']],
                    ],
                ],
                'currentDocument' => ['exists' => true],
            ],
        ]);
    }

    public function deleteComment(string $themeId, string $topicId, string $commentId): bool
    {
        $existing = $this->findComment($themeId, $topicId, $commentId);
        if ($existing === null) {
            return false;
        }

        $deleted = $this->deleteDocument($this->commentPath($themeId, $topicId, $commentId));
        if (!$deleted) {
            return false;
        }

        $topicDocName = $this->documentResourceName($this->topicPath($themeId, $topicId));
        $this->commitWrites([
            [
                'transform' => [
                    'document' => $topicDocName,
                    'fieldTransforms' => [
                        ['fieldPath' => 'commentsCount', 'increment' => ['integerValue' => '-1']],
                    ],
                ],
                'currentDocument' => ['exists' => true],
            ],
        ]);

        return true;
    }

    private function baseUrl(): string
    {
        $origin = $this->emulatorHost !== null && $this->emulatorHost !== ''
            ? 'http://' . rtrim($this->emulatorHost, '/')
            : 'https://firestore.googleapis.com';

        return sprintf('%s/v1/%s', $origin, $this->documentRootPath());
    }

    private function documentRootPath(): string
    {
        return sprintf('projects/%s/databases/(default)/documents', rawurlencode($this->projectId));
    }

    private function documentResourceName(string $relativePath): string
    {
        return $this->documentRootPath() . '/' . ltrim($relativePath, '/');
    }

    private function themesCollection(): string
    {
        return rawurlencode($this->collectionPrefix . 'themes');
    }

    private function themePath(string $themeId): string
    {
        return $this->themesCollection() . '/' . rawurlencode($themeId);
    }

    private function topicsCollection(string $themeId): string
    {
        return $this->themePath($themeId) . '/topics';
    }

    private function topicPath(string $themeId, string $topicId): string
    {
        return $this->topicsCollection($themeId) . '/' . rawurlencode($topicId);
    }

    private function commentsCollection(string $themeId, string $topicId): string
    {
        return $this->topicPath($themeId, $topicId) . '/comments';
    }

    private function commentPath(string $themeId, string $topicId, string $commentId): string
    {
        return $this->commentsCollection($themeId, $topicId) . '/' . rawurlencode($commentId);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function createDocument(string $collectionPath, string $documentId, array $fields): void
    {
        $url = $this->baseUrl() . '/' . ltrim($collectionPath, '/') . '?documentId=' . rawurlencode($documentId);
        $response = $this->authorizedRequest('POST', $url, ['fields' => $fields]);
        if ($response === null) {
            throw new RuntimeException(sprintf(
                'Firestore createDocument failed for %s/%s: no HTTP response',
                $collectionPath,
                $documentId,
            ));
        }

        if ($response['status'] >= 400) {
            $snippet = substr(str_replace(["\r", "\n"], ' ', $response['body']), 0, 500);
            throw new RuntimeException(sprintf(
                'Firestore createDocument failed for %s/%s (status=%d, body=%s)',
                $collectionPath,
                $documentId,
                $response['status'],
                $snippet,
            ));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getDocument(string $relativePath): ?array
    {
        $response = $this->authorizedRequest('GET', $this->baseUrl() . '/' . ltrim($relativePath, '/'));
        if ($response === null || $response['status'] === 404 || $response['status'] >= 400) {
            return null;
        }

        return $this->decodeJson($response['body']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listDocuments(string $collectionPath): array
    {
        $url = $this->baseUrl() . '/' . ltrim($collectionPath, '/') . '?pageSize=500';
        $response = $this->authorizedRequest('GET', $url);
        if ($response === null || $response['status'] === 404 || $response['status'] >= 400) {
            return [];
        }

        $decoded = $this->decodeJson($response['body']);
        $documents = $decoded['documents'] ?? null;
        if (!is_array($documents)) {
            return [];
        }

        $result = [];
        foreach ($documents as $doc) {
            if (is_array($doc)) {
                $result[] = $doc;
            }
        }

        return $result;
    }

    private function deleteDocument(string $relativePath): bool
    {
        $response = $this->authorizedRequest('DELETE', $this->baseUrl() . '/' . ltrim($relativePath, '/'));
        return $response !== null && $response['status'] >= 200 && $response['status'] < 300;
    }

    /**
     * @param list<array<string, mixed>> $writes
     */
    private function commitWrites(array $writes): bool
    {
        $response = $this->authorizedRequest('POST', $this->baseUrl() . ':commit', ['writes' => $writes]);
        return $response !== null && $response['status'] >= 200 && $response['status'] < 300;
    }

    /**
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, body: string, contentType: string|null}|null
     */
    private function authorizedRequest(string $method, string $url, ?array $jsonBody = null): ?array
    {
        $headers = [];
        $token = $this->resolveAccessToken();
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $body = null;
        if ($jsonBody !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($jsonBody, JSON_THROW_ON_ERROR);
        }

        return $this->httpClient->request($method, $url, $headers, $body, 5);
    }

    private function resolveAccessToken(): ?string
    {
        if ($this->emulatorHost !== null && $this->emulatorHost !== '') {
            return null;
        }

        $now = time();
        if ($this->cachedAccessToken !== null && $now < $this->tokenExpiresAt - 60) {
            return $this->cachedAccessToken;
        }

        $response = $this->httpClient->request(
            method: 'GET',
            url: self::METADATA_TOKEN_URL,
            headers: ['Metadata-Flavor' => 'Google'],
            timeoutSeconds: 3,
        );

        if ($response === null || $response['status'] !== 200) {
            error_log(sprintf(
                '[FirestoreBoardRepository] Metadata token request failed (status=%s)',
                $response === null ? 'null' : (string) $response['status'],
            ));
            return null;
        }

        $decoded = $this->decodeJson($response['body']);
        $token = $decoded['access_token'] ?? null;
        $expiresIn = $decoded['expires_in'] ?? 300;
        if (!is_string($token) || $token === '') {
            error_log('[FirestoreBoardRepository] Metadata token response did not contain access_token');
            return null;
        }

        $this->cachedAccessToken = $token;
        $this->tokenExpiresAt = $now + (is_int($expiresIn) ? $expiresIn : 300);

        return $token;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $raw): ?array
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : null;
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $doc
     */
    private function hydrateTopic(array $doc, string $themeId): ?Topic
    {
        $fields = $doc['fields'] ?? null;
        if (!is_array($fields)) {
            return null;
        }

        $statusRaw = $this->strField($fields, 'status', TopicStatus::Pending->value);
        $status = TopicStatus::tryFrom($statusRaw) ?? TopicStatus::Pending;

        $imageDataUrl = $this->strField($fields, 'imageDataUrl');

        return new Topic(
            id: $this->strField($fields, 'id'),
            themeId: $this->strField($fields, 'themeId', $themeId),
            title: $this->strField($fields, 'title'),
            description: $this->strField($fields, 'description'),
            authorName: $this->strField($fields, 'authorName'),
            authorTokenHash: $this->strField($fields, 'authorTokenHash'),
            status: $status,
            likesCount: $this->intField($fields, 'likesCount'),
            commentsCount: $this->intField($fields, 'commentsCount'),
            createdAt: $this->strField($fields, 'createdAt'),
            imageDataUrl: $imageDataUrl !== '' ? $imageDataUrl : null,
        );
    }

    /**
     * @param array<string, mixed> $doc
     */
    private function hydrateComment(array $doc, string $themeId, string $topicId): ?Comment
    {
        $fields = $doc['fields'] ?? null;
        if (!is_array($fields)) {
            return null;
        }

        return new Comment(
            id: $this->strField($fields, 'id'),
            themeId: $this->strField($fields, 'themeId', $themeId),
            topicId: $this->strField($fields, 'topicId', $topicId),
            body: $this->strField($fields, 'body'),
            authorName: $this->strField($fields, 'authorName'),
            authorTokenHash: $this->strField($fields, 'authorTokenHash'),
            createdAt: $this->strField($fields, 'createdAt'),
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function strField(array $fields, string $key, string $default = ''): string
    {
        $entry = $fields[$key] ?? null;
        if (!is_array($entry)) {
            return $default;
        }

        $value = $entry['stringValue'] ?? null;
        return is_string($value) ? $value : $default;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function intField(array $fields, string $key, int $default = 0): int
    {
        $entry = $fields[$key] ?? null;
        if (!is_array($entry)) {
            return $default;
        }

        $value = $entry['integerValue'] ?? null;
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }
}
