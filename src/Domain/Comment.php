<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class Comment
{
    public function __construct(
        public string $id,
        public string $themeId,
        public string $topicId,
        public string $body,
        public string $authorName,
        public string $authorTokenHash,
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
     *     topicId: string,
     *     body: string,
     *     authorName: string,
     *     createdAt: string,
     *     isOwner: bool
     * }
     */
    public function toPublicArray(?string $viewerToken = null): array
    {
        return [
            'id' => $this->id,
            'themeId' => $this->themeId,
            'topicId' => $this->topicId,
            'body' => $this->body,
            'authorName' => $this->authorName,
            'createdAt' => $this->createdAt,
            'isOwner' => $this->isOwnedBy($viewerToken),
        ];
    }
}
