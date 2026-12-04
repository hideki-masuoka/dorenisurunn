<?php

declare(strict_types=1);

namespace App\Infrastructure;

use JsonException;
use RuntimeException;

final readonly class ViteAssetResolver
{
    public function __construct(
        private string $manifestPath,
        private string $entryPoint = 'frontend/src/main.ts',
        private ?string $devServerUrl = null,
        private string $basePath = '/assets',
    ) {}

    public function renderTags(): string
    {
        if ($this->devServerUrl !== null && $this->devServerUrl !== '') {
            $base = rtrim($this->devServerUrl, '/') . rtrim($this->basePath, '/');
            $clientUrl = htmlspecialchars($base . '/@vite/client', ENT_QUOTES, 'UTF-8');
            $entryUrl = htmlspecialchars($base . '/' . ltrim($this->entryPoint, '/'), ENT_QUOTES, 'UTF-8');

            return sprintf(
                "<script type=\"module\" src=\"%s\"></script>\n<script type=\"module\" src=\"%s\"></script>",
                $clientUrl,
                $entryUrl,
            );
        }

        if (!is_file($this->manifestPath) || !is_readable($this->manifestPath)) {
            throw new RuntimeException(
                sprintf('Vite manifest not found at "%s". Run "npm run build" first.', $this->manifestPath),
            );
        }

        $content = file_get_contents($this->manifestPath);
        if ($content === false) {
            throw new RuntimeException(sprintf('Failed to read Vite manifest: %s', $this->manifestPath));
        }

        try {
            $manifest = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException(sprintf('Invalid Vite manifest JSON: %s', $e->getMessage()), 0, $e);
        }

        if (!is_array($manifest) || !isset($manifest[$this->entryPoint]) || !is_array($manifest[$this->entryPoint])) {
            throw new RuntimeException(sprintf('Entry "%s" not found in Vite manifest.', $this->entryPoint));
        }

        $entry = $manifest[$this->entryPoint];
        $tags = [];
        $prefix = rtrim($this->basePath, '/') . '/';

        if (isset($entry['css']) && is_array($entry['css'])) {
            foreach ($entry['css'] as $cssFile) {
                if (is_string($cssFile)) {
                    $href = htmlspecialchars($prefix . ltrim($cssFile, '/'), ENT_QUOTES, 'UTF-8');
                    $tags[] = sprintf('<link rel="stylesheet" href="%s">', $href);
                }
            }
        }

        if (!isset($entry['file']) || !is_string($entry['file'])) {
            throw new RuntimeException(sprintf('Entry "%s" is missing "file" in Vite manifest.', $this->entryPoint));
        }

        $src = htmlspecialchars($prefix . ltrim($entry['file'], '/'), ENT_QUOTES, 'UTF-8');
        $tags[] = sprintf('<script type="module" src="%s"></script>', $src);

        return implode("\n", $tags);
    }
}
