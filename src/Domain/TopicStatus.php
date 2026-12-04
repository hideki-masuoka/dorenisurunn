<?php

declare(strict_types=1);

namespace App\Domain;

enum TopicStatus: string
{
    case Pending = 'pending';
    case Discussing = 'discussing';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '未議論',
            self::Discussing => '話し中',
            self::Done => '完了',
        };
    }
}
