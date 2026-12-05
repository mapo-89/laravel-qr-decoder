<?php

declare(strict_types=1);

namespace Mapo89\QrDecoder;

use RuntimeException;

class QrDecoderException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            'unreadable_image' => 'Image file is not readable.',
            'missing_environment' => 'QR decoder environment is missing. Run qr-decoder:install.',
            'invalid_configuration' => 'QR decoder configuration is invalid.',
            'process_unavailable' => 'QR decoder requires PHP process support (proc_open).',
            'timeout' => 'QR decoder process timed out.',
            'invalid_image' => 'QR decoder image is invalid or unsupported.',
            'unsupported_animation' => 'QR decoder requires a single-frame image.',
            'image_too_large' => 'QR decoder image exceeds the pixel limit.',
            'ambiguous_image' => 'QR decoder image contains different QR codes.',
            'invalid_response' => 'QR decoder returned an invalid response.',
            default => 'QR decoder process failed.',
        });
    }
}
