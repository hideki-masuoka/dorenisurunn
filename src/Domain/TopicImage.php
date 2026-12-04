<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

final class TopicImage
{
    public const int MAX_BYTES = 358400; // 350 KB

    private const array ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    /**
     * Data URL を検証し、MIME タイプとデコード済みバイナリを返す。
     *
     * @return array{mimeType: string, binary: string}
     */
    public static function parseDataUrl(string $dataUrl): array
    {
        $trimmed = trim($dataUrl);
        if (!preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+\/=]+)$/', $trimmed, $matches)) {
            throw new InvalidArgumentException('画像データの形式が不正です。');
        }

        $mimeType = strtolower($matches[1]);
        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new InvalidArgumentException('対応していない画像形式です（JPEG / PNG / WebP / GIF のみ対応）。');
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false || $binary === '') {
            throw new InvalidArgumentException('画像データのデコードに失敗しました。');
        }

        if (strlen($binary) > self::MAX_BYTES) {
            throw new InvalidArgumentException('画像サイズが大きすぎます（350KB以内にしてください）。');
        }

        return [
            'mimeType' => $mimeType,
            'binary' => $binary,
        ];
    }

    public static function normalizeOptionalDataUrl(?string $dataUrl): ?string
    {
        if ($dataUrl === null || trim($dataUrl) === '') {
            return null;
        }

        $parsed = self::parseDataUrl($dataUrl);
        return sprintf('data:%s;base64,%s', $parsed['mimeType'], base64_encode($parsed['binary']));
    }
}
