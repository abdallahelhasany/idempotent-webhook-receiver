<?php

// Vercel serverless entry point for Laravel.
// The deployment filesystem is read-only except /tmp, so:
//  - the sqlite database lives in /tmp (migrated + seeded on cold start;
//    /tmp is per-instance and ephemeral, so demo data resets)
//  - the bootstrap cache and compiled views are written to /tmp

// Serverless defaults, applied only when the variable is not already set,
// so the app boots the same way for CLI deploys, git deploys and the dashboard.
foreach ([
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'LOG_CHANNEL' => 'stderr',
    'SESSION_DRIVER' => 'cookie',
    'SESSION_SECURE_COOKIE' => 'true',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => '/tmp/database.sqlite',
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
    'MAIL_MAILER' => 'log',
    // Demo-only signing secrets so the seeded webhook traffic is accepted on a fresh instance.
    'WEBHOOK_PAYMENTS_SECRET' => 'demo_payments_secret_change_me',
    'WEBHOOK_SHIPPING_SECRET' => 'demo_shipping_secret_change_me',
    'WEBHOOK_SANDBOX_SECRET' => 'demo_sandbox_secret_change_me',
] as $k => $v) {
    if (getenv($k) === false && !isset($_SERVER[$k]) && !isset($_ENV[$k])) {
        putenv("$k=$v");
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
    }
}

require __DIR__ . '/../vendor/autoload.php';

// Vercel sits behind a proxy; mark the request as HTTPS so Laravel
// generates https URLs without changing the app's trust config.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = 443;
}

@mkdir('/tmp/vercel-bootstrap/cache', 0755, true);
@mkdir('/tmp/storage/framework/views', 0755, true);
@mkdir('/tmp/storage/framework/cache', 0755, true);

$app = require __DIR__ . '/../bootstrap/app.php';
$app->useBootstrapPath('/tmp/vercel-bootstrap');

$dbPath = $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '/tmp/database.sqlite';

if (!file_exists($dbPath)) {
    $lock = fopen('/tmp/db-migrate.lock', 'c');
    flock($lock, LOCK_EX);
    if (!file_exists($dbPath)) {
        touch($dbPath);
        $console = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $console->bootstrap();
        $console->call('migrate', ['--seed' => true, '--force' => true]);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}

$app->handleRequest(Illuminate\Http\Request::capture());
