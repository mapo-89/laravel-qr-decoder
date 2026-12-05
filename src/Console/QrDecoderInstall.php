<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder\Console;

use Illuminate\Console\Command;
use Mapo89\QrDecoder\PythonEnvironment;
use Mapo89\QrDecoder\QrDecoderException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class QrDecoderInstall extends Command
{
    protected $signature = 'qr-decoder:install';

    protected $description = 'Set up or update the Python environment for QR Decoder';

    public function handle(PythonEnvironment $environment): int
    {
        $stage = 'create the Python environment';
        try {
            $python = $environment->python();
            $timeout = $environment->timeout('install_timeout', 300);
            $environment->timeout('timeout', 10);
            if (! is_file($python)) {
                $stage = 'check the base Python interpreter';
                $binary = (string) config('qr-decoder.python_binary');
                if (! $this->checkPython($environment, $binary, '--check-base', $timeout)) {
                    return self::FAILURE;
                }
                $stage = 'create the Python environment';
                $create = $environment->process([(string) config('qr-decoder.python_binary'), '-m', 'venv', $environment->directory()], $timeout);
                $create->run();
                if (! $create->isSuccessful()) {
                    $this->error('Could not create the Python environment. Check Python >= 3.12 and venv support.');

                    return self::FAILURE;
                }
            }

            $stage = 'check the Python virtual environment';
            if (! $this->checkPython($environment, $python, '--check-install', $timeout)) {
                return self::FAILURE;
            }

            $stage = 'install QR decoder dependencies';
            $install = $environment->process([
                $python, '-m', 'pip', '--require-virtualenv', 'install', '--disable-pip-version-check', '--no-input', '--only-binary=:all:',
                '-r', dirname(__DIR__, 2).'/python/requirements.txt',
            ], $timeout);
            $install->run(function (string $type, string $output): void {
                $this->output->write($output);
            });
            if (! $install->isSuccessful()) {
                $this->error('Could not install QR decoder dependencies. Check Python >= 3.12, wheel availability and package index access.');

                return self::FAILURE;
            }

            $stage = 'verify the installed Python environment';
            if ($this->call('qr-decoder:doctor') !== self::SUCCESS) {
                $this->error('Installation did not pass the QR decoder self-test. Run qr-decoder:doctor to diagnose the environment.');

                return self::FAILURE;
            }
        } catch (ProcessTimedOutException) {
            $this->error('Timed out while trying to '.$stage.'. Check qr-decoder.install_timeout.');

            return self::FAILURE;
        } catch (QrDecoderException $error) {
            $this->error($error->reason === 'process_unavailable' ? $error->getMessage() : 'QR decoder configuration is invalid. Check qr-decoder.python_path and positive timeout settings.');

            return self::FAILURE;
        } catch (RuntimeException) {
            $this->error('Could not '.$stage.'. Check the configured Python path, executable and permissions.');

            return self::FAILURE;
        }

        $this->info('QR decoder environment is ready.');

        return self::SUCCESS;
    }

    private function checkPython(PythonEnvironment $environment, string $python, string $mode, float $timeout): bool
    {
        $check = $environment->process([$python, '-B', dirname(__DIR__, 2).'/python/check_environment.py', $mode], $timeout);
        $check->run();
        $response = json_decode($check->getOutput(), true);
        if ($check->isSuccessful() && is_array($response) && ($response['ready'] ?? false) === true) {
            return true;
        }

        $reason = is_array($response) ? ($response['error'] ?? null) : null;
        $this->error(match ($reason) {
            'unsupported_python' => 'Python >= 3.12 is required. Choose a supported interpreter or recreate the virtual environment.',
            'missing_venv_support' => 'The base Python interpreter lacks venv or ensurepip support.',
            'not_virtual_environment' => 'The configured Python interpreter is not in a virtual environment. Configure a dedicated venv.',
            'missing_pip' => 'pip is missing from the virtual environment. Repair or recreate it.',
            default => 'Could not check the Python interpreter. Check the configured Python path, executable and permissions.',
        });

        return false;
    }
}
