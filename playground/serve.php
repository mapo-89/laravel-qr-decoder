<?php

use Dotenv\Dotenv;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$port = $argv[1] ?? '8765';
if (! ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535) {
    fwrite(STDERR, "Choose a port between 1024 and 65535.\n");
    exit(1);
}

if (! is_file(__DIR__.'/.env')) {
    $setup = new Process([PHP_BINARY, __DIR__.'/setup.php']);
    $setup->run(fn ($type, $output) => fwrite($type === Process::ERR ? STDERR : STDOUT, $output));
    if (! $setup->isSuccessful()) {
        exit(1);
    }
}
$settings = Dotenv::createArrayBacked(__DIR__)->safeLoad();
$key = $settings['APP_KEY'] ?? '';
if (! is_string($key) || ! str_starts_with($key, 'base64:') || strlen((string) base64_decode(substr($key, 7), true)) !== 32) {
    fwrite(STDERR, "Set a valid APP_KEY in playground/.env before starting the server.\n");
    exit(1);
}

$process = new Process([PHP_BINARY, '-d', 'upload_max_filesize=5M', '-d', 'post_max_size=8M', '-S', '127.0.0.1:'.$port, '-t', __DIR__.'/public', __DIR__.'/router.php'], dirname(__DIR__), [
    'APP_ENV' => 'local',
    'APP_DEBUG' => 'false',
    'APP_KEY' => $key,
    'APP_URL' => 'http://127.0.0.1:'.$port,
    'SESSION_DRIVER' => 'cookie',
    'CACHE_STORE' => 'array',
    'LOG_CHANNEL' => 'stderr',
    'QR_DECODER_PYTHON_PATH' => getenv('QR_DECODER_PYTHON_PATH') ?: ($settings['QR_DECODER_PYTHON_PATH'] ?? dirname(__DIR__).'/python/venv'),
]);
$process->setTimeout(null);
$process->run(fn ($type, $output) => fwrite($type === Process::ERR ? STDERR : STDOUT, $output));
exit($process->getExitCode() ?? 1);
