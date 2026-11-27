<?php

declare(strict_types=1);

/** @var PageTranslations $translations */
/** @var string $retryTarget */
$text = static fn (string $key): string => htmlspecialchars($translations->text($key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetVersion = (string) filemtime(dirname(__DIR__) . '/assets/maintenance.css');
?>
<!doctype html>
<html lang="<?= $translations->language ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= $text('maintenance.title') ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='3' fill='%23cf2030'/%3E%3Cpath d='M21 10a8 8 0 1 0 0 12l-3-3a4 4 0 1 1 0-6z' fill='white'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="/assets/app.css">
    <link rel="stylesheet" href="/assets/maintenance.css?v=<?= $assetVersion ?>">
</head>
<body class="maintenance-page">
    <header class="site-header">
        <div class="topbar"><div class="shell topbar-inner"><strong>CrossChAPP</strong></div></div>
        <div class="main-header"><div class="shell header-inner">
            <a class="wordmark" href="/" aria-label="<?= $text('site.home') ?>">
                <span class="wordmark-main">CrossChAPP</span>
                <span class="wordmark-tagline"><?= $text('site.tagline') ?></span>
            </a>
        </div></div>
    </header>
    <main class="shell maintenance-content">
        <section class="panel maintenance-card" aria-labelledby="maintenance-heading">
            <div class="maintenance-symbol" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none"><circle cx="24" cy="24" r="18"/><path d="M24 13v12l8 5"/></svg></div>
            <p class="section-kicker"><?= $text('maintenance.status') ?></p>
            <h1 id="maintenance-heading"><?= $text('maintenance.heading') ?></h1>
            <p class="maintenance-message"><?= $text('maintenance.message') ?></p>
            <a class="button-link" href="<?= htmlspecialchars($retryTarget, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= $text('maintenance.retry') ?></a>
        </section>
    </main>
</body>
</html>
