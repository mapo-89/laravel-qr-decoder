<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>QR Decoder · Playground</title>
<link rel="stylesheet" href="/assets/playground.css">
</head>
<body><main>
<header><div class="toolbar"><button id="theme" class="theme-button" type="button" aria-label="{{ __('ui.light') }}" title="{{ __('ui.light') }}">
    <svg data-theme-icon="light" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4m0-14.2-1.4 1.4M6.3 17.7l-1.4 1.4"/></svg>
    <svg data-theme-icon="dark" viewBox="0 0 24 24" fill="none" aria-hidden="true" hidden><path d="M20.8 15.3A9 9 0 0 1 8.7 3.2a9 9 0 1 0 12.1 12.1Z"/></svg>
    <svg data-theme-icon="system" viewBox="0 0 24 24" fill="none" aria-hidden="true" hidden><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M12 17v4m-4 0h8"/></svg>
</button><nav aria-label="{{ __('ui.language') }}" class="languages">
    @php($languages = ['en' => 'English', 'de' => 'Deutsch'])
    <details class="language-dropdown" id="language-dropdown">
        <summary aria-label="{{ __('ui.language') }}: {{ $languages[app()->getLocale()] }}" title="{{ $languages[app()->getLocale()] }}">
            @include('partials.flag', ['locale' => app()->getLocale()])
            <svg class="language-chevron" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </summary>
        <div class="language-menu">
            @foreach($languages as $locale => $name)
                <form method="post" action="/language/{{ $locale }}">@csrf
                    <button type="submit" lang="{{ $locale }}" aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">
                        @include('partials.flag', ['locale' => $locale])
                        <span class="language-name">{{ $name }}</span>
                        @if(app()->getLocale() === $locale)<span class="check" aria-hidden="true">✓</span>@endif
                    </button>
                </form>
            @endforeach
        </div>
    </details>
</nav></div><div class="eyebrow" data-i18n="eyebrow">{{ __('ui.eyebrow') }}</div><h1>QR Decoder Playground</h1><p data-i18n="intro">{{ __('ui.intro') }}</p></header>
<div class="grid">
<section><h2 data-i18n="decode_image">{{ __('ui.decode_image') }}</h2>
<form id="decode-form" action="/decode" method="post" enctype="multipart/form-data">@csrf
<div class="dropzone" id="dropzone"><label for="image" data-i18n="drop">{{ __('ui.drop') }}</label><input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" required><p class="meta" data-i18n="formats">{{ __('ui.formats') }}</p></div>
<div class="samples"><span class="meta" data-i18n="sample">{{ __('ui.sample') }}</span><div class="actions"><button type="button" class="secondary" data-sample="self-test" data-i18n="sample_normal">{{ __('ui.sample_normal') }}</button><button type="button" class="secondary" data-sample="dense" data-i18n="sample_dense">{{ __('ui.sample_dense') }}</button></div></div>
<div class="preview-wrap"><img id="preview" hidden alt="{{ __('ui.preview') }}"></div><dl class="image-meta" id="image-meta" hidden><dt data-i18n="file_type">{{ __('ui.file_type') }}</dt><dd id="file-type"></dd><dt data-i18n="file_size">{{ __('ui.file_size') }}</dt><dd id="file-size"></dd><dt data-i18n="dimensions">{{ __('ui.dimensions') }}</dt><dd id="dimensions"></dd></dl>
<button id="decode-button"><span class="spinner" hidden></span> <span data-i18n="decode">{{ __('ui.decode') }}</span></button></form>
<p id="upload-error" class="error" role="alert">@error('image'){{ $message }}@enderror</p></section>
<section><h2 data-i18n="result">{{ __('ui.result') }}</h2>
<p id="result-status" class="status" role="status">@if(isset($failure)){{ $message }}@elseif(isset($result)){{ $result === '' ? __('ui.not_found') : __('ui.found') }} · {{ $elapsed }} ms @else{{ __('ui.empty') }}@endif</p>
<div id="result-panel" @if(!isset($result)) hidden @endif><label for="result" data-i18n="payload">{{ __('ui.payload') }}</label><textarea id="result" readonly>{{ $result ?? '' }}</textarea><div class="actions"><button type="button" id="copy" data-i18n="copy">{{ __('ui.copy') }}</button><button type="button" class="secondary" id="download" data-i18n="download">{{ __('ui.download') }}</button></div></div></section></div>
<section><h2 data-i18n="doctor">{{ __('ui.doctor') }}</h2><p data-i18n="doctor_intro">{{ __('ui.doctor_intro') }}</p><form id="doctor-form" action="/doctor" method="post">@csrf<button id="doctor-button"><span class="spinner" hidden></span> <span data-i18n="run_doctor">{{ __('ui.run_doctor') }}</span></button></form><div id="doctor-panel" @if(!isset($diagnostics)) hidden @endif><p id="doctor-status" role="status">{{ isset($healthy) ? ($healthy ? __('ui.healthy') : __('ui.unhealthy')) : '' }}</p><p class="meta" data-i18n="cli_output">{{ __('ui.cli_output') }}</p><pre id="diagnostics">{{ $diagnostics ?? '' }}</pre></div></section>
<footer>Laravel {{ app()->version() }} · PHP {{ PHP_VERSION }} · <span data-i18n="footer">{{ __('ui.footer') }}</span></footer>
</main>
<div id="playground-config" hidden
     data-translations="{{ json_encode(['en' => trans('ui', [], 'en'), 'de' => trans('ui', [], 'de')], JSON_THROW_ON_ERROR) }}"
     data-result="{{ json_encode(isset($result) ? ['result' => $result, 'elapsed' => $elapsed] : (isset($failure) ? ['failure' => $failure] : null), JSON_THROW_ON_ERROR) }}"
     data-doctor="{{ json_encode(isset($healthy) ? ['healthy' => $healthy, 'diagnostics' => $diagnostics] : null, JSON_THROW_ON_ERROR) }}"></div>
<script src="/assets/playground.js" defer></script>
</body></html>
