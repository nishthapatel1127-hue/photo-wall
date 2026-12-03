<?php
declare(strict_types=1);

/** Read a setting from the real environment first, then from .env. */
function config(string $key, string $default = ''): string
{
    static $file = null;
    if ($file === null) {
        $path = dirname(__DIR__) . '/.env';
        $file = is_file($path) ? (parse_ini_file($path, false, INI_SCANNER_RAW) ?: []) : [];
    }
    $env = getenv($key);
    $value = $env !== false ? $env : ($file[$key] ?? '');
    return $value !== '' ? (string) $value : $default;
}

function config_int(string $key, int $default): int
{
    $value = (int) config($key, (string) $default);
    return $value > 0 ? $value : $default;
}

function storage_dir(): string
{
    $dir = config('STORAGE_DIR', dirname(__DIR__) . '/storage');
    if (!is_dir($dir . '/photos') && !@mkdir($dir . '/photos', 0700, true) && !is_dir($dir . '/photos')) {
        throw new RuntimeException('Storage directory is not writable.');
    }
    return $dir;
}
