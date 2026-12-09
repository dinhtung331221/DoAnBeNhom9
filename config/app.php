<?php

$script = $_SERVER['SCRIPT_NAME'] ?? '';
$basePath = PHP_SAPI !== 'cli-server' && basename($script) === 'index.php'
    ? rtrim(str_replace('\\', '/', dirname($script)), '/')
    : '';
$port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
$scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
$localAddress = $_SERVER['SERVER_ADDR'] ?? '';
$requestHost = explode(':', $_SERVER['HTTP_HOST'] ?? '', 2)[0];
$host = filter_var($localAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $requestHost === $localAddress
    ? $localAddress : 'localhost';
$defaultUrl = $scheme . '://' . $host . ($port && $port !== ($scheme === 'https' ? 443 : 80) ? ':' . $port : '') . $basePath;

return array(
    'name' => 'TableTap',
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim(env('APP_URL', $defaultUrl), '/'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'qr_secret' => env('QR_TOKEN_SECRET', 'change-this-secret-before-production'),
    'upload_max_bytes' => (int) env('UPLOAD_MAX_BYTES', 2097152),
);
