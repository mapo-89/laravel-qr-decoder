<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Mapo89\QrDecoder\QrDecoderServiceProvider;

require_once dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/PlaygroundLocale.php';

$storage = __DIR__.'/storage';
foreach (['framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $directory) {
    if (! is_dir($storage.'/'.$directory)) {
        mkdir($storage.'/'.$directory, 0700, true);
    }
}

$app = Application::configure(basePath: dirname(__DIR__))
    ->withProviders([QrDecoderServiceProvider::class])
    ->withRouting(web: __DIR__.'/routes.php')
    ->withMiddleware(fn (Middleware $middleware) => $middleware->appendToGroup('web', PlaygroundLocale::class))
    ->withExceptions()
    ->create();
$app->useEnvironmentPath(__DIR__);
$app->useLangPath(__DIR__.'/lang');
$app->useStoragePath($storage);
$app->useBootstrapPath($storage.'/bootstrap');
if (! is_dir($app->bootstrapPath('cache'))) {
    mkdir($app->bootstrapPath('cache'), 0700, true);
}

$app->booting(function () use ($app): void {
    $app['config']->set('view.paths', [__DIR__.'/resources']);
});

return $app;
