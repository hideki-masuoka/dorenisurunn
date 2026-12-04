<?php

declare(strict_types=1);

namespace App\Domain;

final class IdGenerator
{
    /**
     * URL-safe なランダム識別子を生成する。
     *
     * @param int<1, max> $bytes
     */
    public static function generate(int $bytes = 6): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
