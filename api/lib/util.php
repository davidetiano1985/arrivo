<?php
declare(strict_types=1);

/** Errore HTTP con messaggio da mostrare all'utente. */
final class HttpError extends RuntimeException
{
    /** @var int */
    public $status;

    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

/** Interrompe la richiesta con un errore JSON {error}. */
function fail(string $message, int $status = 400): void
{
    throw new HttpError($message, $status);
}

/** ID stringa in stile cuid (25 caratteri, prefisso "c"). */
function new_id(): string
{
    return 'c' . bin2hex(random_bytes(12));
}

/** Token casuale esadecimale (default 64 caratteri). */
function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/** Data/ora corrente UTC nel formato DATETIME(3) di MySQL. */
function now_db(int $offsetSeconds = 0): string
{
    $d = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    if ($offsetSeconds !== 0) {
        $d = $d->modify(($offsetSeconds >= 0 ? '+' : '') . $offsetSeconds . ' seconds');
    }
    return $d->format('Y-m-d H:i:s.v');
}

/** Converte un DATETIME di MySQL (UTC) in ISO 8601 con "Z", o null. */
function iso(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        $d = new DateTimeImmutable($value, new DateTimeZone('UTC'));
    } catch (Exception $e) {
        return null;
    }
    return $d->format('Y-m-d\TH:i:s.v\Z');
}

/** true se la data DATETIME (UTC) è nel passato. */
function is_past(?string $value): bool
{
    if ($value === null || $value === '') {
        return true;
    }
    return strtotime($value . ' UTC') < time();
}

function str_starts(string $haystack, string $needle): bool
{
    return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
}

function str_has(string $haystack, string $needle): bool
{
    return $needle === '' || strpos($haystack, $needle) !== false;
}

function valid_email(string $email): bool
{
    return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email)
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Lunghezza in caratteri (UTF-8). */
function str_len(string $s): int
{
    return mb_strlen($s, 'UTF-8');
}

/** Tronca a $max caratteri (UTF-8). */
function str_cut(string $s, int $max): string
{
    return mb_substr($s, 0, $max, 'UTF-8');
}

/** slug minuscolo a-z0-9 separato da trattini (accenti rimossi). */
function slugify(string $text): string
{
    $map = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'œ' => 'oe', 'æ' => 'ae',
    ];
    $s = mb_strtolower($text, 'UTF-8');
    $s = strtr($s, $map);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($t)) {
            $s = $t;
        }
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-');
}

/** Escape HTML per i template email. */
function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Percorso interno sicuro per i redirect ("/qualcosa", mai "//host"). */
function safe_path(?string $path, string $fallback = '/'): string
{
    $path = (string) $path;
    if ($path === '' || $path[0] !== '/' || str_starts($path, '//') || str_starts($path, '/\\')) {
        return $fallback;
    }
    return $path;
}
