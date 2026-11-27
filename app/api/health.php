<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database.php';

Database::probeAvailability();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

echo json_encode([
    'ok' => true
], JSON_UNESCAPED_UNICODE);
