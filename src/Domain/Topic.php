<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class Topic
{
    public function __construct(
        public string $id,
        public string $themeId,
        public string $title,
        public string $description,
        public string $authorName,
        public string $authorTokenHash,
        public TopicStatus $status,
        public int $likesCount,
        public int $commentsCount,
        public string $createdAt,
    ) {}

    public function isOwnedBy(?string $plainToken): bool
    {
        return TokenHasher::matches($this->authorTokenHash, $plainToken);
    }

    /**
     * クライアント公開用の配列へ変換する（authorTokenHash は含めない）。
     *
     * @return array{
     *     id: string,
     *     themeId: string,
     *     title: string,
     *     description: string,
     *     authorName: string,
     *     status: string,
     *     likesCount: int,
     *     commentsCount: int,
     *     createdAt: string,
     *     isOwner: bool
     * }
     */
    public function toPublicArray(?string $viewerToken = null): array
    {
        return [
            'id' => $this->id,
            'themeId' => $this->themeId,
            'title' => $this->title,
            'description' => $this->description,
            'authorName' => $this->authorName,
            'status' => $this->status->value,
            'likesCount' => $this->likesCount,
            'commentsCount' => $this->commentsCount,
            'createdAt' => $this->createdAt,
            'isOwner' => $this->isOwnedBy($viewerToken),
        ];
    }
}
