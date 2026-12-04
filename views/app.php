<?php

declare(strict_types=1);

/**
 * @var string $pageTitle
 * @var string $pageDescription
 * @var string $initialDataJson
 * @var string $viteAssetTags
 */

$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($pageTitle) ?></title>
    <meta name="description" content="<?= $e($pageDescription) ?>">
    <meta name="theme-color" content="#155e4b">

    <!-- OGP / SNS -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="dorenisurunn">
    <meta property="og:title" content="<?= $e($pageTitle) ?>">
    <meta property="og:description" content="<?= $e($pageDescription) ?>">
    <meta property="og:locale" content="ja_JP">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= $e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= $e($pageDescription) ?>">

    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='10' fill='%23155e4b'/%3E%3Ctext x='50%25' y='53%25' dominant-baseline='middle' text-anchor='middle' fill='%23f6f4ee' font-family='sans-serif' font-weight='700' font-size='28'%3ED%3C/text%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600;700&family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">
</head>
<body>
    <div id="app"></div>

    <noscript>
        <main style="max-width: 640px; margin: 2rem auto; padding: 0 1rem; font-family: sans-serif; line-height: 1.7;">
            <h1><?= $e($pageTitle) ?></h1>
            <p><?= $e($pageDescription) ?></p>
            <p>このアプリを利用するには JavaScript を有効にしてください。</p>
        </main>
    </noscript>

    <script id="initial-data" type="application/json"><?= $initialDataJson ?></script>
    <?= $viteAssetTags . "\n" ?>
</body>
</html>
