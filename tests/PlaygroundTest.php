<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Mapo89\QrDecoder\QrDecoder;

final class PlaygroundTest extends TestCase
{
    public function createApplication()
    {
        $app = require dirname(__DIR__).'/playground/bootstrap.php';
        $app->loadEnvironmentFrom('.env.testing');
        $app->make(Kernel::class)->bootstrap();
        $app->instance('env', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('session.driver', 'array');

        return $app;
    }

    public function test_negotiates_supported_languages_and_falls_back_to_english(): void
    {
        foreach (['de-DE' => 'de', 'en-GB' => 'en', 'fr-FR' => 'en'] as $header => $locale) {
            $this->get('/', ['Accept-Language' => $header])->assertOk()->assertSee('<html lang="'.$locale.'">', false);
        }
    }

    public function test_manual_language_choice_overrides_browser_language(): void
    {
        $this->post('/language/de')->assertRedirect('/')->assertCookie('qr_playground_locale', 'de');
        $this->withCookie('qr_playground_locale', 'de')->get('/', ['Accept-Language' => 'en'])->assertOk()->assertSee('Sprache: Deutsch');
        $this->post('/language/fr')->assertNotFound();
    }

    public function test_upload_passes_a_local_file_to_the_decoder_and_displays_escaped_text(): void
    {
        $decoder = $this->createMock(QrDecoder::class);
        $decoder->expects($this->once())->method('decode')->willReturnCallback(function (string $path): string {
            $this->assertFileExists($path);

            return '<example>QR payload</example>';
        });
        $this->app->instance(QrDecoder::class, $decoder);
        $image = UploadedFile::fake()->createWithContent('qr.png', file_get_contents(dirname(__DIR__).'/python/fixtures/self-test.png'));
        $this->post('/decode', ['image' => $image])->assertOk()->assertSee('QR payload')->assertSee('&lt;example&gt;', false);
    }

    public function test_json_decode_preserves_exact_payload_and_language_survives_separate_requests(): void
    {
        $payload = "\n  QR payload\r\n\t日本語  ";
        $decoder = $this->createMock(QrDecoder::class);
        $decoder->expects($this->once())->method('decode')->willReturn($payload);
        $this->app->instance(QrDecoder::class, $decoder);
        $image = UploadedFile::fake()->createWithContent('qr.png', file_get_contents(dirname(__DIR__).'/python/fixtures/self-test.png'));
        $this->postJson('/decode', ['image' => $image])->assertOk()->assertJsonPath('result', $payload);
        $this->postJson('/language/de')->assertOk()->assertJsonPath('locale', 'de')->assertCookie('qr_playground_locale', 'de');
        $this->postJson('/decode')->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_example_images_are_available_to_the_upload_ui(): void
    {
        foreach (['self-test', 'dense'] as $name) {
            $this->get('/examples/'.$name)->assertOk()->assertHeader('Content-Type', 'image/png');
        }
        $this->get('/examples/unknown')->assertNotFound();
    }
}
