<?php

use Illuminate\Http\Request;

class PlaygroundLocale
{
    public function handle(Request $request, Closure $next): mixed
    {
        $locale = $request->cookie('qr_playground_locale', $request->getPreferredLanguage(['en', 'de']) ?? 'en');
        if (! in_array($locale, ['en', 'de'], true)) {
            $locale = 'en';
        }
        app()->setLocale($locale);

        return $next($request);
    }
}
