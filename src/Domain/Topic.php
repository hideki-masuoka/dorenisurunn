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
        public ?string $imageDataUrl = null,
    ) {}

    public function isOwnedBy(?string $plainToken): bool
    {
        return TokenHasher::matches($this->authorTokenHash, $plainToken);
    }

    public function imageUrl(): ?string
    {
        if ($this->imageDataUrl === null || $this->imageDataUrl === '') {
            return null;
        }

        return sprintf(
            '/api/themes/%s/topics/%s/image?v=%s',
            rawurlencode($this->themeId),
            rawurlencode($this->id),
            substr(sha1($this->imageDataUrl), 0, 8),
        );
    }

    /**
     * クライアント公開用の配列へ変換する（authorTokenHash・imageDataUrl は含めない）。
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
     *     imageUrl: ?string,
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
            'imageUrl' => $this->imageUrl(),
            'isOwner' => $this->isOwnedBy($viewerToken),
        ];
    }
}
