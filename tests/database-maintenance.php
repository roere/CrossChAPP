<?php

declare(strict_types=1);

$appRoot = is_file(__DIR__ . '/../app/src/Database.php') ? __DIR__ . '/../app' : '/var/www/html';
require_once $appRoot . '/src/Database.php';

$checks = 0;
$check = static function (bool $condition, string $description) use (&$checks): void {
    if (!$condition) throw new RuntimeException($description);
    $checks++;
};
$exception = static function (string $state, int $code): PDOException {
    $exception = new PDOException('Synthetic database exception.');
    $exception->errorInfo = [$state, $code, 'Synthetic details must not be published.'];
    return $exception;
};
foreach ([2002, 2003, 2005, 2006, 2013, 2055] as $code) {
    $check(DatabaseMaintenance::isConnectionFailure($exception('HY000', $code), 'mysql'), 'An unreachable MySQL server is classified.');
}
$check(DatabaseMaintenance::isConnectionFailure($exception('08001', 0), 'mysql'), 'A connection SQLSTATE is classified.');
foreach ([1045, 1049, 1044, 1064, 1146, 2000] as $code) {
    $check(!DatabaseMaintenance::isConnectionFailure($exception('HY000', $code), 'mysql'), 'Credentials, missing schema and SQL errors are not maintenance.');
}
$check(!DatabaseMaintenance::isConnectionFailure($exception('23000', 19), 'sqlite'), 'SQLite constraint errors are not outages.');
$check(DatabaseMaintenance::isConnectionFailure($exception('HY000', 14), 'sqlite'), 'A failed SQLite open is classified.');
$check(!DatabaseMaintenance::isConnectionFailure($exception('08001', 0), 'other'), 'An unknown driver is not classified.');
foreach (['/' => '/', '/chapter_kurzlink' => '/chapter_kurzlink', '/?view=login&return_view=vertretung' => '/?view=login&return_view=vertretung', '//example.test/path' => '/', '/\\example.test' => '/', "/\nexample.test" => '/', 'https://example.test/' => '/', 'javascript:alert(1)' => '/', '' => '/'] as $requestTarget => $expected) {
    $check(DatabaseMaintenance::retryTarget($requestTarget) === $expected, 'Retry preserves only safe origin-relative request targets.');
}
$original = $exception('HY000', 2002);
try {
    DatabaseMaintenance::handle($original, 'mysql');
    throw new RuntimeException('CLI must retain its original exception.');
} catch (PDOException $caught) {
    $check($caught === $original, 'CLI retains the original PDO exception.');
}

$originalLanguage = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;
foreach (['' => 'de', 'fr-FR' => 'de', 'en-US,en;q=0.9' => 'en', 'en;q=0.2,de-DE;q=0.8' => 'de', 'de;q=0,en;q=1' => 'en', 'en;q=0' => 'de', '../../en' => 'de'] as $header => $expected) {
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $header;
    $translations = PageTranslations::forRequest();
    $check($translations->language === $expected, 'Browser language preferences are respected.');
    $check($translations->text('maintenance.message') !== '', 'Both languages provide the public outage message.');
}
if ($originalLanguage === null) unset($_SERVER['HTTP_ACCEPT_LANGUAGE']); else $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $originalLanguage;
$german = require $appRoot . '/locales/de.php';
$english = require $appRoot . '/locales/en.php';
$check(array_keys($german) === array_keys($english), 'Both catalogs contain the same keys.');
try {
    (new PageTranslations())->text('missing');
    throw new RuntimeException('Unknown messages must not get hard-coded fallback text.');
} catch (LogicException) {
    $check(true, 'Missing keys fail explicitly.');
}

$dataRoot = $appRoot === '/var/www/html' ? '/var/www/data' : dirname(__DIR__);
$directory = $dataRoot . '/.recovery/maintenance-unit-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('Cannot create isolated test directory.');
$environment = [];
foreach (['CROSSCHAPP_DB_DRIVER', 'CROSSCHAPP_DB_PATH', 'CROSSCHAPP_DB_HOST', 'CROSSCHAPP_DB_PORT'] as $key) $environment[$key] = getenv($key);
try {
    putenv('CROSSCHAPP_DB_DRIVER=sqlite');
    putenv('CROSSCHAPP_DB_PATH=' . $directory . '/probe.sqlite');
    $database = new PDO('sqlite:' . $directory . '/probe.sqlite');
    $database->exec('CREATE TABLE sentinel (value TEXT)');
    $database->exec("INSERT INTO sentinel VALUES ('unchanged')");
    $database = null;
    $before = hash_file('sha256', $directory . '/probe.sqlite');
    Database::probeAvailability();
    $check(hash_file('sha256', $directory . '/probe.sqlite') === $before, 'A successful health probe does not change a database byte.');
    $database = new PDO('sqlite:' . $directory . '/probe.sqlite');
    $check((int) $database->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table'")->fetchColumn() === 1, 'Health never creates application schema.');
    $database = null;
    putenv('CROSSCHAPP_DB_PATH=' . $directory . '/missing.sqlite');
    try {
        Database::probeAvailability();
        throw new RuntimeException('Missing SQLite must be unavailable.');
    } catch (PDOException $caught) {
        $check(DatabaseMaintenance::isConnectionFailure($caught, 'sqlite'), 'Health detects a missing SQLite database.');
    }
    $check(!file_exists($directory . '/missing.sqlite'), 'Health does not create a missing database.');
    putenv('CROSSCHAPP_DB_DRIVER=mysql');
    putenv('CROSSCHAPP_DB_HOST=127.0.0.1');
    putenv('CROSSCHAPP_DB_PORT=1');
    try {
        new Database();
        throw new RuntimeException('Unreachable local MySQL must fail.');
    } catch (PDOException $caught) {
        $check(DatabaseMaintenance::isConnectionFailure($caught, 'mysql'), 'Real PDO connection refusal remains a CLI exception.');
    }
    // Keep existing migration errors outside the connection-failure response path.
    try {
        new Database($directory . '/probe.sqlite');
        // This valid database is migrated normally, so intentionally break a required table next.
        $database = new PDO('sqlite:' . $directory . '/probe.sqlite');
        $database->exec('DROP TABLE organizations');
        $database->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY)');
        $database = null;
        new Database($directory . '/probe.sqlite');
        throw new RuntimeException('A schema error must fail.');
    } catch (PDOException $caught) {
        $check(!DatabaseMaintenance::isConnectionFailure($caught, 'sqlite'), 'Migration/schema exceptions are not reclassified as maintenance.');
    }
} finally {
    foreach ($environment as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}

echo 'PASS ' . $checks . " database maintenance checks\n";
