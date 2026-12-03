<?php
declare(strict_types=1);

/**
 * Risposta JSON e fine richiesta.
 * @param mixed $data
 */
function json_out($data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

/** Redirect verso un percorso del sito (sempre su app_url, mai sull'host della richiesta). */
function redirect_to(string $path): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, max-age=0');
        header('Location: ' . app_url() . safe_path($path), true, 302);
    }
    exit;
}

/** Corpo della richiesta: JSON se presente, altrimenti form POST. */
function body(): array
{
    static $parsed = null;
    if ($parsed !== null) {
        return $parsed;
    }
    $parsed = [];
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $parsed = $decoded;
        }
    }
    if (!$parsed && !empty($_POST)) {
        $parsed = $_POST;
    }
    return $parsed;
}

/** Stringa dal corpo, con trim. Valori non stringa → ''. */
function in_str(string $key, int $max = 0): string
{
    $b = body();
    $v = $b[$key] ?? '';
    if (is_int($v) || is_float($v)) {
        $v = (string) $v;
    }
    if (!is_string($v)) {
        return '';
    }
    $v = trim($v);
    return $max > 0 ? str_cut($v, $max) : $v;
}

/** Stringa dal corpo senza trim (password). */
function in_raw(string $key): string
{
    $b = body();
    $v = $b[$key] ?? '';
    return is_string($v) ? $v : '';
}

/** Booleano dal corpo. */
function in_bool(string $key): bool
{
    $b = body();
    $v = $b[$key] ?? false;
    return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on';
}

/** Parametro querystring stringa con trim. */
function q_str(string $key, int $max = 200): string
{
    $v = $_GET[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    return str_cut(trim($v), $max);
}

/** Parametro querystring intero con limiti. */
function q_int(string $key, int $default, int $min, int $max): int
{
    $v = $_GET[$key] ?? null;
    if (!is_string($v) || !preg_match('/^-?\d+$/', $v)) {
        return $default;
    }
    return max($min, min($max, (int) $v));
}

/** IP del client (Aruba: REMOTE_ADDR; X-Forwarded-For solo se REMOTE_ADDR è privato). */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    // Dietro il proxy di Aruba REMOTE_ADDR è il proxy: l'IP vero è l'ultimo aggiunto
    // in X-Forwarded-For (quello scritto dal proxy, non falsificabile dal client).
    $behindProxy = (bool) config('trust_proxy', false)
        || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    if ($xff !== '' && $behindProxy) {
        $parts = explode(',', $xff);
        $last = trim((string) end($parts));
        if (filter_var($last, FILTER_VALIDATE_IP) !== false) {
            return $last;
        }
    }
    return $ip;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return str_starts(app_url(), 'https://') && ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

/**
 * Protezione CSRF per le richieste che modificano dati:
 * - header personalizzato X-Requested-With: arrivo (i form cross-site non possono inviarlo)
 * - se presente, Origin deve coincidere con il sito
 */
function require_same_origin(): void
{
    $xrw = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    if ($xrw !== 'arrivo') {
        fail('Richiesta non valida.', 403);
    }
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '') {
        $allowed = [app_url()];
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host !== '') {
            $allowed[] = 'https://' . $host;
            $allowed[] = 'http://' . $host;
        }
        if (!in_array(rtrim($origin, '/'), $allowed, true)) {
            fail('Origine non consentita.', 403);
        }
    }
}
