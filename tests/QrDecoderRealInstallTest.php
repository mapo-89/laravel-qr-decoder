<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder\Tests;

use Illuminate\Filesystem\Filesystem;
use Mapo89\QrDecoder\PythonEnvironment;
use Mapo89\QrDecoder\QrDecoder;
use Mapo89\QrDecoder\QrDecoderServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('real-install')]
final class QrDecoderRealInstallTest extends TestCase
{
    private string $directory;

    protected function getPackageProviders($app): array
    {
        return [QrDecoderServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/qr install '.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
        config([
            'qr-decoder.python_path' => $this->directory,
            'qr-decoder.python_binary' => getenv('QR_DECODER_TEST_PYTHON') ?: (PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem)->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_installs_verifies_and_reuses_a_real_virtual_environment(): void
    {
        $environment = $this->app->make(PythonEnvironment::class);
        $this->assertFileDoesNotExist($environment->python());

        $this->artisan('qr-decoder:install')
            ->expectsOutputToContain('QR decoder self-test passed.')
            ->expectsOutputToContain('QR decoder environment is ready.')
            ->assertExitCode(0);

        $this->assertFileExists($environment->directory().'/pyvenv.cfg');
        $this->assertFileExists($environment->python());
        $this->assertSame('qr-decoder-self-test', $this->app->make(QrDecoder::class)->decode(dirname(__DIR__).'/python/fixtures/self-test.png'));

        $marker = $environment->directory().'/keep.txt';
        file_put_contents($marker, 'existing environment');
        $missingBinary = $this->directory.'/missing-python';
        $this->assertFileDoesNotExist($missingBinary);
        config(['qr-decoder.python_binary' => $missingBinary]);
        $this->artisan('qr-decoder:install')
            ->expectsOutputToContain('QR decoder self-test passed.')
            ->expectsOutputToContain('QR decoder environment is ready.')
            ->assertExitCode(0);

        $this->assertSame('existing environment', file_get_contents($marker));
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('QR decoder self-test passed.')->assertExitCode(0);
    }
}
