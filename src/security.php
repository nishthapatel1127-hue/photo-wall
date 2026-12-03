<?php
declare(strict_types=1);

const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I/L

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(), 'path' => '/']);
    session_start();
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function security_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf_valid(mixed $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/** Fails closed: an unset or placeholder key never grants access. */
function key_matches(string $configName, mixed $given): bool
{
    $expected = config($configName);
    if ($expected === '' || str_starts_with($expected, 'change-me')) {
        return false;
    }
    return is_string($given) && hash_equals($expected, $given);
}

function new_return_code(): string
{
    $code = '';
    for ($i = 0; $i < 8; $i++) {
        $code .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
    }
    return substr($code, 0, 4) . '-' . substr($code, 4);
}

function hash_code(string $code): string
{
    return hash('sha256', preg_replace('/[^A-Z0-9]/', '', strtoupper($code)));
}

/** Record an attempt; returns false once $max is reached within $seconds. */
function rate_limit(string $action, int $max, int $seconds): bool
{
    $bucket = $action . ':' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'cli');
    return write_transaction(function () use ($bucket, $max, $seconds): bool {
        query('DELETE FROM attempts WHERE created_at < ?', [time() - 3600]);
        $count = (int) query(
            'SELECT COUNT(*) FROM attempts WHERE bucket = ? AND created_at > ?',
            [$bucket, time() - $seconds]
        )->fetchColumn();
        if ($count >= $max) {
            return false;
        }
        query('INSERT INTO attempts (bucket, created_at) VALUES (?, ?)', [$bucket, time()]);
        return true;
    });
}
