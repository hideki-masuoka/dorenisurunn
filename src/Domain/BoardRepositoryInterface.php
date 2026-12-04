<?php

declare(strict_types=1);

namespace App\Domain;

interface BoardRepositoryInterface
{
    public function createTheme(Theme $theme): void;

    public function findTheme(string $themeId): ?Theme;

    /**
     * @return list<Topic>
     */
    public function listTopicsByTheme(string $themeId): array;

    public function findTopic(string $themeId, string $topicId): ?Topic;

    public function createTopic(Topic $topic): void;

    public function incrementTopicLikes(string $themeId, string $topicId): ?Topic;

    public function updateTopicStatus(string $themeId, string $topicId, TopicStatus $status): ?Topic;

    public function updateTopicContent(
        string $themeId,
        string $topicId,
        string $title,
        string $description,
        ?string $imageDataUrl,
    ): ?Topic;

    public function deleteTopic(string $themeId, string $topicId): bool;

    /**
     * @return list<Comment>
     */
    public function listCommentsByTopic(string $themeId, string $topicId): array;

    public function findComment(string $themeId, string $topicId, string $commentId): ?Comment;

    public function createComment(Comment $comment): void;

    public function deleteComment(string $themeId, string $topicId, string $commentId): bool;
}
