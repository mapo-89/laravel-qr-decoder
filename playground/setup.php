<?php

$path = __DIR__.'/.env';
if (is_file($path)) {
    fwrite(STDOUT, "Existing playground/.env retained.\n");
    exit(0);
}

$config = file_get_contents(__DIR__.'/.env.example');
$config = str_replace('APP_KEY=', 'APP_KEY=base64:'.base64_encode(random_bytes(32)), $config);
$config .= "\n".'QR_DECODER_PYTHON_PATH="'.str_replace('\\', '/', dirname(__DIR__)).'/python/venv"'.PHP_EOL;
$previousUmask = umask(0077);
$handle = fopen($path, 'x');
umask($previousUmask);
if ($handle === false) {
    exit(1);
}
chmod($path, 0600);
fwrite($handle, $config);
fclose($handle);
fwrite(STDOUT, "Created playground/.env. Adjust the Python path if needed.\n");
