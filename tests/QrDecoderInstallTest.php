<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder\Tests;

use Mapo89\QrDecoder\PythonEnvironment;
use Mapo89\QrDecoder\QrDecoderServiceProvider;
use Orchestra\Testbench\TestCase;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

final class QrDecoderInstallTest extends TestCase
{
    private const HEALTHY = 'echo json_encode(["python" => "3.12.16", "dependencies" => ["pillow" => "13.0.0", "zxing-cpp" => "3.2.0.post1"]]);';

    protected function getPackageProviders($app): array
    {
        return [QrDecoderServiceProvider::class];
    }

    private function environment(bool $existing, array $scripts): void
    {
        $environment = $this->createPartialMock(PythonEnvironment::class, ['python', 'directory', 'process']);
        $environment->method('python')->willReturn($existing ? PHP_BINARY : __DIR__.'/missing-python', PHP_BINARY);
        $environment->method('directory')->willReturn('/test-environment/venv');
        $environment->expects($this->exactly(count($scripts)))->method('process')->willReturnCallback(
            function (array $command, float $timeout) use (&$scripts): Process {
                $doctor = count($command) === 3 && $command[1] === '-B';
                $this->assertSame($doctor ? 10.0 : 300.0, $timeout);
                $script = array_shift($scripts);
                if (($command[2] ?? null) === 'venv') {
                    $this->assertSame(['-m', 'venv', '/test-environment/venv'], array_slice($command, 1));
                } elseif ($doctor || in_array(end($command), ['--check-base', '--check-install'], true)) {
                    $this->assertSame('-B', $command[1]);
                    $this->assertSame(realpath(__DIR__.'/../python/check_environment.py'), realpath($command[2]));
                } else {
                    $this->assertSame(['-m', 'pip', '--require-virtualenv', 'install'], array_slice($command, 1, 4));
                    $this->assertContains('--only-binary=:all:', $command);
                    $this->assertSame(realpath(__DIR__.'/../python/requirements.txt'), realpath(end($command)));
                }

                return new Process([PHP_BINARY, '-r', $script], null, null, null, $timeout);
            },
        );
        $this->app->instance(PythonEnvironment::class, $environment);
    }

    public function test_creates_an_environment_and_installs_dependencies(): void
    {
        $this->environment(false, ['echo json_encode(["ready" => true]);', 'exit(0);', 'echo json_encode(["ready" => true]);', 'echo "Dependencies installed";', self::HEALTHY]);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('QR decoder environment is ready.')->assertExitCode(0);
    }

    public function test_repeated_installation_reuses_an_existing_environment(): void
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->environment(true, ['echo json_encode(["ready" => true]);', 'exit(0);', self::HEALTHY]);
            $this->artisan('qr-decoder:install')->assertExitCode(0);
        }
    }

    public function test_reports_failure_when_installation_self_test_fails(): void
    {
        $this->environment(true, ['echo json_encode(["ready" => true]);', 'exit(0);', 'echo json_encode(["error" => "self_test_failed"]); exit(1);']);
        $this->artisan('qr-decoder:install')
            ->expectsOutputToContain('The QR decoder self-test failed.')
            ->expectsOutputToContain('Installation did not pass the QR decoder self-test.')
            ->doesntExpectOutputToContain('QR decoder environment is ready.')
            ->assertExitCode(1);
    }

    public function test_rejects_invalid_decode_timeout_before_installing(): void
    {
        config(['qr-decoder.timeout' => 0]);
        $this->environment(false, []);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('positive timeout settings')->assertExitCode(1);
    }

    public function test_reports_creation_failure(): void
    {
        $this->environment(false, ['echo json_encode(["ready" => true]);', 'exit(1);']);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('Could not create the Python environment.')->assertExitCode(1);
    }

    public function test_reports_dependency_installation_failure(): void
    {
        $this->environment(true, ['echo json_encode(["ready" => true]);', 'exit(1);']);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('Could not install QR decoder dependencies.')->assertExitCode(1);
    }

    public function test_rejects_an_unsupported_base_interpreter_before_creating_files(): void
    {
        $this->environment(false, ['echo json_encode(["error" => "unsupported_python"]); exit(1);']);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('Python >= 3.12 is required')->assertExitCode(1);
    }

    public function test_never_installs_into_a_non_virtual_environment(): void
    {
        $this->environment(true, ['echo json_encode(["error" => "not_virtual_environment"]); exit(1);']);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('not in a virtual environment')->assertExitCode(1);
    }

    public function test_reports_missing_pip_before_installing_dependencies(): void
    {
        $this->environment(true, ['echo json_encode(["error" => "missing_pip"]); exit(1);']);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('pip is missing')->assertExitCode(1);
    }

    public function test_reports_timeout_without_a_stack_trace(): void
    {
        $environment = $this->createStub(PythonEnvironment::class);
        $environment->method('python')->willReturn(PHP_BINARY);
        $environment->method('process')->willReturn(new Process([PHP_BINARY, '-r', 'usleep(2000000);'], null, null, null, 0.05));
        $this->app->instance(PythonEnvironment::class, $environment);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('Timed out while trying to check the Python virtual environment.')->assertExitCode(1);
    }

    public function test_reports_an_unavailable_python_executable(): void
    {
        $environment = $this->createStub(PythonEnvironment::class);
        $environment->method('python')->willReturn(PHP_BINARY);
        $environment->method('process')->willThrowException(new RuntimeException('private startup detail'));
        $this->app->instance(PythonEnvironment::class, $environment);
        $this->artisan('qr-decoder:install')->expectsOutputToContain('Check the configured Python path, executable and permissions.')->assertExitCode(1);
    }

    public function test_rejects_invalid_install_timeouts_before_creating_an_environment(): void
    {
        foreach ([0, -1, '', 'invalid', false, null, INF, NAN] as $timeout) {
            config(['qr-decoder.install_timeout' => $timeout]);
            $environment = $this->createPartialMock(PythonEnvironment::class, ['python', 'process']);
            $environment->method('python')->willReturn(PHP_BINARY);
            $environment->expects($this->never())->method('process');
            $this->app->instance(PythonEnvironment::class, $environment);
            $this->artisan('qr-decoder:install')->expectsOutputToContain('positive timeout settings')->assertExitCode(1);
        }
    }
}
