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
 * ローカル開発・テスト向けの JSON ファイル永続化リポジトリ。
 *
 * @phpstan-type ThemeRecord array{id: string, title: string, description: string, createdAt: string}
 * @phpstan-type TopicRecord array{id: string, themeId: string, title: string, description: string, authorName: string, authorTokenHash: string, status: string, likesCount: int, commentsCount: int, createdAt: string, imageDataUrl?: ?string}
 * @phpstan-type CommentRecord array{id: string, themeId: string, topicId: string, body: string, authorName: string, authorTokenHash: string, createdAt: string}
 * @phpstan-type BoardState array{themes: array<string, ThemeRecord>, topics: array<string, TopicRecord>, comments: array<string, CommentRecord>}
 */
final class JsonFileBoardRepository implements BoardRepositoryInterface
{
    public function __construct(private readonly string $filePath) {}

    public function createTheme(Theme $theme): void
    {
        $this->mutate(static function (array $state) use ($theme): array {
            $state['themes'][$theme->id] = $theme->toArray();
            return [$state, null];
        });
    }

    public function findTheme(string $themeId): ?Theme
    {
        $state = $this->readState();
        $row = $state['themes'][$themeId] ?? null;
        if ($row === null) {
            return null;
        }

        return new Theme(
            id: $row['id'],
            title: $row['title'],
            description: $row['description'],
            createdAt: $row['createdAt'],
        );
    }

    public function listTopicsByTheme(string $themeId): array
    {
        $state = $this->readState();
        $topics = [];
        foreach ($state['topics'] as $row) {
            if ($row['themeId'] === $themeId) {
                $topics[] = $this->hydrateTopic($row);
            }
        }

        usort($topics, static fn (Topic $a, Topic $b): int => strcmp($b->createdAt, $a->createdAt));

        return $topics;
    }

    public function findTopic(string $themeId, string $topicId): ?Topic
    {
        $state = $this->readState();
        $row = $state['topics'][$topicId] ?? null;
        if ($row === null || $row['themeId'] !== $themeId) {
            return null;
        }

        return $this->hydrateTopic($row);
    }

    public function createTopic(Topic $topic): void
    {
        $this->mutate(static function (array $state) use ($topic): array {
            $state['topics'][$topic->id] = [
                'id' => $topic->id,
                'themeId' => $topic->themeId,
                'title' => $topic->title,
                'description' => $topic->description,
                'authorName' => $topic->authorName,
                'authorTokenHash' => $topic->authorTokenHash,
                'status' => $topic->status->value,
                'likesCount' => $topic->likesCount,
                'commentsCount' => $topic->commentsCount,
                'createdAt' => $topic->createdAt,
                'imageDataUrl' => $topic->imageDataUrl,
            ];
            return [$state, null];
        });
    }

    public function incrementTopicLikes(string $themeId, string $topicId): ?Topic
    {
        /** @var ?Topic */
        return $this->mutate(function (array $state) use ($themeId, $topicId): array {
            $row = $state['topics'][$topicId] ?? null;
            if ($row === null || $row['themeId'] !== $themeId) {
                return [$state, null];
            }

            $row['likesCount']++;
            $state['topics'][$topicId] = $row;

            return [$state, $this->hydrateTopic($row)];
        });
    }

    public function updateTopicStatus(string $themeId, string $topicId, TopicStatus $status): ?Topic
    {
        /** @var ?Topic */
        return $this->mutate(function (array $state) use ($themeId, $topicId, $status): array {
            $row = $state['topics'][$topicId] ?? null;
            if ($row === null || $row['themeId'] !== $themeId) {
                return [$state, null];
            }

            $row['status'] = $status->value;
            $state['topics'][$topicId] = $row;

            return [$state, $this->hydrateTopic($row)];
        });
    }

    public function updateTopicContent(
        string $themeId,
        string $topicId,
        string $title,
        string $description,
        ?string $imageDataUrl,
    ): ?Topic {
        /** @var ?Topic */
        return $this->mutate(function (array $state) use ($themeId, $topicId, $title, $description, $imageDataUrl): array {
            $row = $state['topics'][$topicId] ?? null;
            if ($row === null || $row['themeId'] !== $themeId) {
                return [$state, null];
            }

            $row['title'] = $title;
            $row['description'] = $description;
            $row['imageDataUrl'] = $imageDataUrl;
            $state['topics'][$topicId] = $row;

            return [$state, $this->hydrateTopic($row)];
        });
    }

    public function deleteTopic(string $themeId, string $topicId): bool
    {
        /** @var bool */
        return $this->mutate(static function (array $state) use ($themeId, $topicId): array {
            $row = $state['topics'][$topicId] ?? null;
            if ($row === null || $row['themeId'] !== $themeId) {
                return [$state, false];
            }

            unset($state['topics'][$topicId]);
            foreach ($state['comments'] as $commentId => $commentRow) {
                if ($commentRow['themeId'] === $themeId && $commentRow['topicId'] === $topicId) {
                    unset($state['comments'][$commentId]);
                }
            }

            return [$state, true];
        });
    }

    public function listCommentsByTopic(string $themeId, string $topicId): array
    {
        $state = $this->readState();
        $comments = [];
        foreach ($state['comments'] as $row) {
            if ($row['themeId'] === $themeId && $row['topicId'] === $topicId) {
                $comments[] = $this->hydrateComment($row);
            }
        }

        usort($comments, static fn (Comment $a, Comment $b): int => strcmp($a->createdAt, $b->createdAt));

        return $comments;
    }

    public function findComment(string $themeId, string $topicId, string $commentId): ?Comment
    {
        $state = $this->readState();
        $row = $state['comments'][$commentId] ?? null;
        if ($row === null || $row['themeId'] !== $themeId || $row['topicId'] !== $topicId) {
            return null;
        }

        return $this->hydrateComment($row);
    }

    public function createComment(Comment $comment): void
    {
        $this->mutate(static function (array $state) use ($comment): array {
            $state['comments'][$comment->id] = [
                'id' => $comment->id,
                'themeId' => $comment->themeId,
                'topicId' => $comment->topicId,
                'body' => $comment->body,
                'authorName' => $comment->authorName,
                'authorTokenHash' => $comment->authorTokenHash,
                'createdAt' => $comment->createdAt,
            ];

            if (isset($state['topics'][$comment->topicId])) {
                $state['topics'][$comment->topicId]['commentsCount']++;
            }

            return [$state, null];
        });
    }

    public function deleteComment(string $themeId, string $topicId, string $commentId): bool
    {
        /** @var bool */
        return $this->mutate(static function (array $state) use ($themeId, $topicId, $commentId): array {
            $row = $state['comments'][$commentId] ?? null;
            if ($row === null || $row['themeId'] !== $themeId || $row['topicId'] !== $topicId) {
                return [$state, false];
            }

            unset($state['comments'][$commentId]);
            if (isset($state['topics'][$topicId]) && $state['topics'][$topicId]['commentsCount'] > 0) {
                $state['topics'][$topicId]['commentsCount']--;
            }

            return [$state, true];
        });
    }

    /**
     * @param TopicRecord $row
     */
    private function hydrateTopic(array $row): Topic
    {
        return new Topic(
            id: $row['id'],
            themeId: $row['themeId'],
            title: $row['title'],
            description: $row['description'],
            authorName: $row['authorName'],
            authorTokenHash: $row['authorTokenHash'],
            status: TopicStatus::from($row['status']),
            likesCount: $row['likesCount'],
            commentsCount: $row['commentsCount'],
            createdAt: $row['createdAt'],
            imageDataUrl: $row['imageDataUrl'] ?? null,
        );
    }

    /**
     * @param CommentRecord $row
     */
    private function hydrateComment(array $row): Comment
    {
        return new Comment(
            id: $row['id'],
            themeId: $row['themeId'],
            topicId: $row['topicId'],
            body: $row['body'],
            authorName: $row['authorName'],
            authorTokenHash: $row['authorTokenHash'],
            createdAt: $row['createdAt'],
        );
    }

    /**
     * @return BoardState
     */
    private function readState(): array
    {
        if (!file_exists($this->filePath)) {
            return ['themes' => [], 'topics' => [], 'comments' => []];
        }

        $handle = fopen($this->filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Failed to open board data file: ' . $this->filePath);
        }

        try {
            flock($handle, LOCK_SH);
            $content = stream_get_contents($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        return $this->decodeState($content === false ? '' : $content);
    }

    /**
     * @template T
     * @param callable(BoardState): array{0: BoardState, 1: T} $mutator
     * @return T
     */
    private function mutate(callable $mutator): mixed
    {
        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Failed to create data directory: ' . $dir);
        }

        $handle = fopen($this->filePath, 'c+b');
        if ($handle === false) {
            throw new RuntimeException('Failed to open board data file: ' . $this->filePath);
        }

        try {
            flock($handle, LOCK_EX);
            $content = stream_get_contents($handle);
            $state = $this->decodeState($content === false ? '' : $content);
            [$nextState, $result] = $mutator($state);

            $encoded = json_encode($nextState, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $encoded);
            fflush($handle);
            flock($handle, LOCK_UN);

            return $result;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return BoardState
     */
    private function decodeState(string $raw): array
    {
        if (trim($raw) === '') {
            return ['themes' => [], 'topics' => [], 'comments' => []];
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            return ['themes' => [], 'topics' => [], 'comments' => []];
        }

        return [
            'themes' => is_array($decoded['themes'] ?? null) ? $decoded['themes'] : [],
            'topics' => is_array($decoded['topics'] ?? null) ? $decoded['topics'] : [],
            'comments' => is_array($decoded['comments'] ?? null) ? $decoded['comments'] : [],
        ];
    }
}
