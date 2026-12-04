<?php

declare(strict_types=1);

namespace App\Domain;

final class TokenHasher
{
    public static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public static function matches(string $expectedHash, ?string $plainToken): bool
    {
        if ($expectedHash === '' || $plainToken === null || $plainToken === '') {
            return false;
        }

        return hash_equals($expectedHash, self::hash($plainToken));
    }
}
