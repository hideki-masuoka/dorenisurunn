<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\BoardRepositoryInterface;
use App\Domain\Comment;
use App\Domain\IdGenerator;
use App\Domain\Theme;
use App\Domain\TokenHasher;
use App\Domain\Topic;
use App\Domain\TopicImage;
use App\Domain\TopicStatus;
use InvalidArgumentException;

final readonly class BoardService
{
    public function __construct(private BoardRepositoryInterface $repository) {}

    public function createTheme(string $title, string $description): Theme
    {
        $cleanTitle = $this->requireText($title, 'テーマタイトル', 100);
        $cleanDesc = $this->optionalText($description, '説明', 500);

        $theme = new Theme(
            id: IdGenerator::generate(6),
            title: $cleanTitle,
            description: $cleanDesc,
            createdAt: $this->nowIso(),
        );

        $this->repository->createTheme($theme);

        return $theme;
    }

    /**
     * @return array{
     *     theme: array{id: string, title: string, description: string, createdAt: string},
     *     topics: list<array{
     *         id: string,
     *         themeId: string,
     *         title: string,
     *         description: string,
     *         authorName: string,
     *         status: string,
     *         likesCount: int,
     *         commentsCount: int,
     *         createdAt: string,
     *         imageUrl: ?string,
     *         isOwner: bool
     *     }>
     * }|null
     */
    public function getThemeBoard(string $themeId, ?string $viewerToken = null): ?array
    {
        $theme = $this->repository->findTheme($themeId);
        if ($theme === null) {
            return null;
        }

        $topics = array_map(
            static fn (Topic $topic): array => $topic->toPublicArray($viewerToken),
            $this->repository->listTopicsByTheme($themeId),
        );

        return [
            'theme' => $theme->toArray(),
            'topics' => $topics,
        ];
    }

    public function createTopic(
        string $themeId,
        string $title,
        string $description,
        string $authorName,
        string $authorToken,
        ?string $imageDataUrl = null,
    ): Topic {
        if ($this->repository->findTheme($themeId) === null) {
            throw new ResourceNotFoundException('指定されたテーマが見つかりません。');
        }

        $cleanTitle = $this->requireText($title, '話題のタイトル', 120);
        $cleanDesc = $this->optionalText($description, '詳細', 1000);
        $cleanAuthor = $this->optionalText($authorName, 'ニックネーム', 40);
        $cleanToken = $this->requireToken($authorToken);
        $normalizedImage = TopicImage::normalizeOptionalDataUrl($imageDataUrl);

        $topic = new Topic(
            id: IdGenerator::generate(6),
            themeId: $themeId,
            title: $cleanTitle,
            description: $cleanDesc,
            authorName: $cleanAuthor,
            authorTokenHash: TokenHasher::hash($cleanToken),
            status: TopicStatus::Pending,
            likesCount: 0,
            commentsCount: 0,
            createdAt: $this->nowIso(),
            imageDataUrl: $normalizedImage,
        );

        $this->repository->createTopic($topic);

        return $topic;
    }

    /**
     * @return array{mimeType: string, binary: string}|null
     */
    public function getTopicImage(string $themeId, string $topicId): ?array
    {
        $topic = $this->repository->findTopic($themeId, $topicId);
        if ($topic === null || $topic->imageDataUrl === null || $topic->imageDataUrl === '') {
            return null;
        }

        try {
            return TopicImage::parseDataUrl($topic->imageDataUrl);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function likeTopic(string $themeId, string $topicId): ?Topic
    {
        return $this->repository->incrementTopicLikes($themeId, $topicId);
    }

    public function changeTopicStatus(string $themeId, string $topicId, string $statusRaw): ?Topic
    {
        $status = TopicStatus::tryFrom(trim($statusRaw));
        if ($status === null) {
            throw new InvalidArgumentException('不正なステータスです。');
        }

        return $this->repository->updateTopicStatus($themeId, $topicId, $status);
    }

    /**
     * @return array{status: 'updated'|'not_found'|'forbidden', topic: ?Topic}
     */
    public function updateTopic(
        string $themeId,
        string $topicId,
        string $title,
        string $description,
        string $imageAction,
        ?string $imageDataUrl,
        ?string $authorToken,
    ): array {
        $existing = $this->repository->findTopic($themeId, $topicId);
        if ($existing === null) {
            return ['status' => 'not_found', 'topic' => null];
        }

        if (!$existing->isOwnedBy($authorToken)) {
            return ['status' => 'forbidden', 'topic' => null];
        }

        $cleanTitle = $this->requireText($title, '話題のタイトル', 120);
        $cleanDesc = $this->optionalText($description, '詳細', 1000);

        $nextImage = match ($imageAction) {
            'keep', '' => $existing->imageDataUrl,
            'remove' => null,
            'replace' => TopicImage::normalizeOptionalDataUrl($imageDataUrl),
            default => throw new InvalidArgumentException('不正な画像操作です。'),
        };

        $updated = $this->repository->updateTopicContent($themeId, $topicId, $cleanTitle, $cleanDesc, $nextImage);
        if ($updated === null) {
            return ['status' => 'not_found', 'topic' => null];
        }

        return ['status' => 'updated', 'topic' => $updated];
    }

    /**
     * @return 'deleted'|'not_found'|'forbidden'
     */
    public function deleteTopic(string $themeId, string $topicId, ?string $authorToken): string
    {
        $topic = $this->repository->findTopic($themeId, $topicId);
        if ($topic === null) {
            return 'not_found';
        }

        if (!$topic->isOwnedBy($authorToken)) {
            return 'forbidden';
        }

        return $this->repository->deleteTopic($themeId, $topicId) ? 'deleted' : 'not_found';
    }

    /**
     * @return array{
     *     theme: array{id: string, title: string, description: string, createdAt: string},
     *     topic: array{
     *         id: string,
     *         themeId: string,
     *         title: string,
     *         description: string,
     *         authorName: string,
     *         status: string,
     *         likesCount: int,
     *         commentsCount: int,
     *         createdAt: string,
     *         imageUrl: ?string,
     *         isOwner: bool
     *     },
     *     comments: list<array{
     *         id: string,
     *         themeId: string,
     *         topicId: string,
     *         body: string,
     *         authorName: string,
     *         createdAt: string,
     *         isOwner: bool
     *     }>
     * }|null
     */
    public function getTopicDetail(string $themeId, string $topicId, ?string $viewerToken = null): ?array
    {
        $theme = $this->repository->findTheme($themeId);
        if ($theme === null) {
            return null;
        }

        $topic = $this->repository->findTopic($themeId, $topicId);
        if ($topic === null) {
            return null;
        }

        $comments = array_map(
            static fn (Comment $comment): array => $comment->toPublicArray($viewerToken),
            $this->repository->listCommentsByTopic($themeId, $topicId),
        );

        return [
            'theme' => $theme->toArray(),
            'topic' => $topic->toPublicArray($viewerToken),
            'comments' => $comments,
        ];
    }

    public function createComment(
        string $themeId,
        string $topicId,
        string $body,
        string $authorName,
        string $authorToken,
    ): Comment {
        if ($this->repository->findTopic($themeId, $topicId) === null) {
            throw new ResourceNotFoundException('指定された話題が見つかりません。');
        }

        $cleanBody = $this->requireText($body, 'コメント本文', 1000);
        $cleanAuthor = $this->optionalText($authorName, 'ニックネーム', 40);
        $cleanToken = $this->requireToken($authorToken);

        $comment = new Comment(
            id: IdGenerator::generate(6),
            themeId: $themeId,
            topicId: $topicId,
            body: $cleanBody,
            authorName: $cleanAuthor,
            authorTokenHash: TokenHasher::hash($cleanToken),
            createdAt: $this->nowIso(),
        );

        $this->repository->createComment($comment);

        return $comment;
    }

    /**
     * @return 'deleted'|'not_found'|'forbidden'
     */
    public function deleteComment(
        string $themeId,
        string $topicId,
        string $commentId,
        ?string $authorToken,
    ): string {
        $comment = $this->repository->findComment($themeId, $topicId, $commentId);
        if ($comment === null) {
            return 'not_found';
        }

        if (!$comment->isOwnedBy($authorToken)) {
            return 'forbidden';
        }

        return $this->repository->deleteComment($themeId, $topicId, $commentId) ? 'deleted' : 'not_found';
    }

    private function requireText(string $value, string $label, int $maxLength): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException(sprintf('%sを入力してください。', $label));
        }

        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            throw new InvalidArgumentException(sprintf('%sは%d文字以内で入力してください。', $label, $maxLength));
        }

        return $trimmed;
    }

    private function optionalText(string $value, string $label, int $maxLength): string
    {
        $trimmed = trim($value);
        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            throw new InvalidArgumentException(sprintf('%sは%d文字以内で入力してください。', $label, $maxLength));
        }

        return $trimmed;
    }

    private function requireToken(string $token): string
    {
        $trimmed = trim($token);
        if ($trimmed === '') {
            throw new InvalidArgumentException('投稿者トークンが必要です。');
        }

        return $trimmed;
    }

    private function nowIso(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }
}
