<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder\Tests;

use Mapo89\QrDecoder\PythonEnvironment;
use Mapo89\QrDecoder\QrDecoderServiceProvider;
use Orchestra\Testbench\TestCase;
use Symfony\Component\Process\Process;

final class QrDecoderDoctorTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [QrDecoderServiceProvider::class];
    }

    private function environment(string $script): void
    {
        $environment = $this->createPartialMock(PythonEnvironment::class, ['python', 'process']);
        $environment->method('python')->willReturn(PHP_BINARY);
        $environment->expects($this->once())->method('process')->willReturnCallback(fn (array $command, float $timeout): Process => new Process([PHP_BINARY, '-r', $script], null, null, null, $timeout));
        $this->app->instance(PythonEnvironment::class, $environment);
    }

    public function test_reports_dependency_drift(): void
    {
        $this->environment('echo json_encode(["error" => "incompatible_dependency"]); exit(1);');
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('dependencies do not match this package')->assertExitCode(1);
    }

    public function test_reports_an_unsupported_interpreter(): void
    {
        $this->environment('echo json_encode(["error" => "unsupported_python"]); exit(1);');
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('Python >= 3.12 is required')->assertExitCode(1);
    }

    public function test_reports_a_non_virtual_interpreter(): void
    {
        $this->environment('echo json_encode(["error" => "not_virtual_environment"]); exit(1);');
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('not in a virtual environment')->assertExitCode(1);
    }

    public function test_reports_missing_pip(): void
    {
        $this->environment('echo json_encode(["error" => "missing_pip"]); exit(1);');
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('pip is missing')->assertExitCode(1);
    }

    public function test_handles_unstructured_output_without_exposing_it(): void
    {
        $this->environment('echo "private startup detail"; exit(1);');
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('Could not check the QR decoder environment')->doesntExpectOutputToContain('private startup detail')->assertExitCode(1);
    }

    public function test_times_out_a_broken_environment(): void
    {
        config(['qr-decoder.timeout' => '0.05']);
        $this->environment('usleep(2000000);');
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('diagnostics timed out')->assertExitCode(1);
    }

    public function test_reports_a_missing_environment(): void
    {
        config(['qr-decoder.python_path' => __DIR__.'/missing-python-environment']);
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('environment is missing')->assertExitCode(1);
    }

    public function test_validates_configuration_before_starting_python(): void
    {
        config(['qr-decoder.install_timeout' => -1]);
        $environment = $this->createPartialMock(PythonEnvironment::class, ['process']);
        $environment->expects($this->never())->method('process');
        $this->app->instance(PythonEnvironment::class, $environment);
        $this->artisan('qr-decoder:doctor')->expectsOutputToContain('positive timeout settings')->assertExitCode(1);
    }
}
