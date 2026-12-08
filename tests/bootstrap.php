<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

// Keep phpunit off the demo database even when the container already exported DB_*.
foreach ([
    'APP_ENV' => 'testing',
    'BCRYPT_ROUNDS' => '4',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'DB_CONNECTION' => 'pgsql',
    'DB_DATABASE' => 'tenantforge_testing',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

if ((getenv('DB_CONNECTION') ?: '') !== 'pgsql') {
    return;
}

$host = getenv('DB_HOST') ?: 'postgres';
$port = getenv('DB_PORT') ?: '5432';
$user = getenv('DB_USERNAME') ?: 'tenantforge';
$pass = getenv('DB_PASSWORD') ?: 'tenantforge';
$name = getenv('DB_DATABASE') ?: 'tenantforge_testing';

$pdo = new PDO("pgsql:host={$host};port={$port};dbname=tenantforge", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$exists = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
$exists->execute([$name]);

if (! $exists->fetchColumn()) {
    $pdo->exec('CREATE DATABASE "'.$name.'"');
}
