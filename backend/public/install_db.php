<?php

declare(strict_types=1);

$expectedToken = 'wp_mig_9f3c8a71e4b2d065';
$providedToken = (string) ($_GET['token'] ?? '');

if (! hash_equals($expectedToken, $providedToken)) {
    http_response_code(403);
    header('Content-Type: text/plain');
    echo "Forbidden\n";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';

/** @var \Illuminate\Contracts\Console\Kernel $kernel */
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);

$kernel->call('config:clear');
echo $kernel->output();

$exitCode = $kernel->call('migrate', ['--force' => true]);
echo $kernel->output();
echo "\nMigrate exit code: {$exitCode}\n";

if ($exitCode === 0) {
    @unlink(__FILE__);
    echo "Installer removed.\n";
}
