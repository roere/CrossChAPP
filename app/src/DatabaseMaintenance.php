<?php

declare(strict_types=1);

require_once __DIR__ . '/PageTranslations.php';

final class DatabaseMaintenance
{
    public static function retryTarget(string $requestTarget): string
    {
        // An origin-relative link preserves the requested chapter/view without becoming an open redirect.
        if (!str_starts_with($requestTarget, '/') || str_starts_with($requestTarget, '//') || strlen($requestTarget) > 8192 || preg_match('/[\\\\\x00-\x20\x7f]/', $requestTarget) === 1) return '/';
        return $requestTarget;
    }

    /** Called only around connection establishment (or the read-only health probe). */
    public static function isConnectionFailure(PDOException $exception, string $driver): bool
    {
        $state = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($driver === 'mysql') {
            return str_starts_with($state, '08') || in_array($driverCode, [2002, 2003, 2005, 2006, 2013, 2055], true);
        }
        return $driver === 'sqlite' && $driverCode === 14; // SQLITE_CANTOPEN; SQL/schema errors are not outages.
    }

    public static function handle(PDOException $exception, string $driver): never
    {
        if (PHP_SAPI === 'cli' || !self::isConnectionFailure($exception, $driver)) throw $exception;

        // Do not log exception messages: PDO can include hosts, users and paths.
        error_log('crosschapp.database_unavailable');
        $translations = PageTranslations::forRequest();
        http_response_code(503);
        header('Cache-Control: no-store, max-age=0');
        header('Retry-After: 60');
        header('Content-Language: ' . $translations->language);
        header('Vary: Accept-Language');
        header('X-Content-Type-Options: nosniff');
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (is_string($path) && str_starts_with($path, '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'code' => 'database_unavailable', 'error' => $translations->text('maintenance.message')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
            $retryTarget = self::retryTarget((string) ($_SERVER['REQUEST_URI'] ?? '/'));
            require dirname(__DIR__) . '/views/maintenance.php';
        }
        exit;
    }
}
