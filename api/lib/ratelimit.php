<?php
declare(strict_types=1);

/**
 * Rate limit per IP salvato su MySQL (l'hosting condiviso non ha Redis).
 * Superato il limite → errore 429.
 */
function rate_limit(string $bucket, int $max, int $windowSeconds): void
{
    $key = str_cut($bucket . ':' . client_ip(), 191);
    $row = db_row('SELECT `cnt`, `resetAt` FROM `rate_limits` WHERE `k` = ?', [$key]);

    if ($row === null || is_past((string) $row['resetAt'])) {
        db_exec(
            'REPLACE INTO `rate_limits` (`k`, `cnt`, `resetAt`) VALUES (?, 1, ?)',
            [$key, now_db($windowSeconds)]
        );
        // pulizia occasionale delle righe scadute
        if (random_int(1, 50) === 1) {
            db_exec('DELETE FROM `rate_limits` WHERE `resetAt` < ?', [now_db()]);
        }
        return;
    }

    if ((int) $row['cnt'] >= $max) {
        header('Retry-After: 60');
        fail('Troppe richieste. Riprova tra qualche minuto.', 429);
    }
    db_exec('UPDATE `rate_limits` SET `cnt` = `cnt` + 1 WHERE `k` = ?', [$key]);
}
