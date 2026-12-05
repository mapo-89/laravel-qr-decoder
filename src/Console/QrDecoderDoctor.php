<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder\Console;

use Illuminate\Console\Command;
use JsonException;
use Mapo89\QrDecoder\PythonEnvironment;
use Mapo89\QrDecoder\QrDecoderException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class QrDecoderDoctor extends Command
{
    protected $signature = 'qr-decoder:doctor';

    protected $description = 'Check the Python environment, dependencies and QR decoding without changing files';

    public function handle(PythonEnvironment $environment): int
    {
        try {
            $timeout = $environment->timeout('timeout', 10);
            $environment->timeout('install_timeout', 300);
            $python = $environment->python();
            if (! is_file($python)) {
                $this->error('QR decoder environment is missing. Run qr-decoder:install.');

                return self::FAILURE;
            }
            $process = $environment->process([$python, '-B', dirname(__DIR__, 2).'/python/check_environment.py'], $timeout);
            $process->run();
            $response = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            if (! $process->isSuccessful()) {
                $reason = is_array($response) ? ($response['error'] ?? null) : null;
                $this->error(match ($reason) {
                    'unsupported_python' => 'Python >= 3.12 is required. Recreate the environment with a supported interpreter.',
                    'not_virtual_environment' => 'The configured Python interpreter is not in a virtual environment. Configure a dedicated venv.',
                    'missing_pip' => 'pip is missing from the virtual environment. Repair or recreate it.',
                    'missing_dependency' => 'QR decoder dependencies are missing. Run qr-decoder:install.',
                    'incompatible_dependency' => 'QR decoder dependencies do not match this package. Run qr-decoder:install.',
                    'self_test_failed' => 'The QR decoder self-test failed.',
                    default => 'The Python environment could not run the decoder. Check executable permissions and native modules, then run qr-decoder:install.',
                });

                return self::FAILURE;
            }
            if (! is_array($response) || ! is_string($response['python'] ?? null) || ! is_array($response['dependencies'] ?? null)) {
                throw new JsonException;
            }
            $this->line('Python: '.$response['python']);
            foreach (['pillow', 'zxing-cpp'] as $name) {
                if (! is_string($response['dependencies'][$name] ?? null)) {
                    throw new JsonException;
                }
                $this->line($name.': '.$response['dependencies'][$name]);
            }
        } catch (QrDecoderException $error) {
            $this->error($error->reason === 'process_unavailable' ? $error->getMessage() : 'QR decoder configuration is invalid. Check positive timeout settings.');

            return self::FAILURE;
        } catch (ProcessTimedOutException) {
            $this->error('QR decoder diagnostics timed out. Check qr-decoder.timeout.');

            return self::FAILURE;
        } catch (RuntimeException|JsonException) {
            $this->error('Could not check the QR decoder environment. Check the Python path, executable and dependencies.');

            return self::FAILURE;
        }
        $this->info('QR decoder self-test passed.');

        return self::SUCCESS;
    }
}
