<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class Theme
{
    public function __construct(
        public string $id,
        public string $title,
        public string $description,
        public string $createdAt,
    ) {}

    /**
     * @return array{id: string, title: string, description: string, createdAt: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'createdAt' => $this->createdAt,
        ];
    }
}
