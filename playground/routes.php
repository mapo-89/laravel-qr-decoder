<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Mapo89\QrDecoder\QrDecoder;
use Mapo89\QrDecoder\QrDecoderException;

Route::get('/', fn () => view('decoder'));
Route::post('/language/{locale}', function (Request $request, string $locale) {
    $response = $request->expectsJson() ? response()->json(['locale' => $locale]) : redirect('/');

    return $response->withCookie(cookie('qr_playground_locale', $locale, 60 * 24 * 365, '/'));
})->whereIn('locale', ['en', 'de']);
Route::post('/decode', function (Request $request, QrDecoder $decoder) {
    $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120']], ['image.*' => __('ui.validation')]);
    $start = hrtime(true);
    try {
        $result = $decoder->decode($request->file('image')->getPathname());

        $data = ['result' => $result, 'elapsed' => round((hrtime(true) - $start) / 1e6, 1)];

        return $request->expectsJson() ? response()->json($data) : view('decoder', $data);
    } catch (QrDecoderException $error) {
        $data = ['failure' => $error->reason, 'message' => __('ui.errors.'.$error->reason)];

        return $request->expectsJson() ? response()->json($data, 422) : view('decoder', $data);
    }
});
Route::post('/doctor', function (Request $request) {
    $status = Artisan::call('qr-decoder:doctor');

    $data = ['diagnostics' => Artisan::output(), 'healthy' => $status === 0];

    return $request->expectsJson() ? response()->json($data) : view('decoder', $data);
});

Route::get('/examples/{name}', fn (string $name) => response()->file(dirname(__DIR__).'/python/fixtures/'.$name.'.png', ['Content-Type' => 'image/png']))->whereIn('name', ['self-test', 'dense']);

Route::get('/assets/{name}', fn (string $name) => response()->file(__DIR__.'/public/assets/'.$name, [
    'Content-Type' => $name === 'playground.css' ? 'text/css; charset=utf-8' : 'application/javascript; charset=utf-8',
]))->whereIn('name', ['playground.css', 'playground.js']);
