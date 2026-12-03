<?php
/**
 * Bootstrap comune a tutte le richieste API.
 * Compatibile PHP >= 7.4.
 */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

define('API_ROOT', dirname(__DIR__));

require __DIR__ . '/util.php';
require __DIR__ . '/http.php';
require __DIR__ . '/router.php';
require __DIR__ . '/db.php';
require __DIR__ . '/ratelimit.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/format.php';

// ── Gestione errori: mai stampare dettagli interni al client ────────────────
set_error_handler(function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function (Throwable $e): void {
    if ($e instanceof HttpError) {
        json_out(['error' => $e->getMessage()], $e->status);
    }
    error_log('[arrivo-api] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $msg = 'Errore interno del server.';
    if (config('debug', false)) {
        $msg .= ' ' . $e->getMessage();
    }
    json_out(['error' => $msg], 500);
});

// ── Configurazione ──────────────────────────────────────────────────────────
$GLOBALS['__arrivo_config'] = null;
$configFile = API_ROOT . '/config.php';
if (is_file($configFile)) {
    $GLOBALS['__arrivo_config'] = require $configFile;
}

/**
 * Legge un valore di configurazione con notazione a punti: config('db.host').
 * @param mixed $default
 * @return mixed
 */
function config(string $key, $default = null)
{
    $cfg = $GLOBALS['__arrivo_config'];
    if (!is_array($cfg)) {
        return $default;
    }
    $cur = $cfg;
    foreach (explode('.', $key) as $part) {
        if (!is_array($cur) || !array_key_exists($part, $cur)) {
            return $default;
        }
        $cur = $cur[$part];
    }
    return $cur;
}

function app_url(): string
{
    return rtrim((string) config('app_url', 'https://www.arrivoapp.it'), '/');
}

if (!is_array($GLOBALS['__arrivo_config'])) {
    json_out(['error' => 'Servizio non ancora configurato.'], 503);
}
