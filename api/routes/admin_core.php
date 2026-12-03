<?php
/**
 * Area admin — statistiche (sidebar + dashboard) e ricerca globale (command palette).
 * Tutti gli endpoint richiedono super_admin.
 *
 * Le vecchie tabelle SystemAlert/SystemEvent/ApiMetric non esistono più:
 * lo stato del sistema si basa solo su richieste pendenti, utenti con molti
 * tentativi di login falliti e login falliti negli ultimi 10 minuti.
 */
declare(strict_types=1);

// ─── Statistiche ────────────────────────────────────────────────────────────
// GET /api/admin/stats — usato dalla sidebar (polling 60s) e dalla dashboard
route_get('/admin/stats', function (): array {
    require_super_admin();
    return ac_stats();
});

// ─── Ricerca globale (command palette ⌘K) ───────────────────────────────────
// GET /api/admin/search?q=mario
route_get('/admin/search', function (): array {
    $admin = require_super_admin();

    $q = q_str('q', 100);
    if (str_len($q) < 2) {
        return ['users' => [], 'restaurants' => [], 'logs' => []];
    }

    $like = ac_like($q);

    // "#123" o "123" → cerca anche per ID numerico
    $numericId = null;
    if (preg_match('/^#?(\d{1,9})$/', $q, $m)) {
        $numericId = (int) $m[1];
    }

    $userParams = [$like, $like, $like, $like];
    $userSql = "SELECT `id`, `numericId`, `firstName`, `lastName`, `email`, `role`, `suspended`
                  FROM `users`
                 WHERE `firstName` LIKE ? ESCAPE '!'
                    OR `lastName` LIKE ? ESCAPE '!'
                    OR `email` LIKE ? ESCAPE '!'
                    OR CONCAT_WS(' ', `firstName`, `lastName`) LIKE ? ESCAPE '!'";
    if ($numericId !== null) {
        $userSql .= ' OR `numericId` = ?';
        $userParams[] = $numericId;
    }
    $userSql .= ' ORDER BY `createdAt` DESC LIMIT 8';
    $users = db_rows($userSql, $userParams);

    $restaurants = db_rows(
        "SELECT `id`, `name`, `city`, `status`, `slug`
           FROM `restaurants`
          WHERE `name` LIKE ? ESCAPE '!'
             OR `email` LIKE ? ESCAPE '!'
             OR `city` LIKE ? ESCAPE '!'
             OR `slug` LIKE ? ESCAPE '!'
          ORDER BY `createdAt` DESC
          LIMIT 5",
        [$like, $like, $like, $like]
    );

    // Le voci "admin.search" (questa stessa ricerca) sono rumore: escluse dai risultati
    $logs = db_rows(
        "SELECT `id`, `createdAt`, `action`, `adminEmail`, `targetEmail`, `details`
           FROM `admin_logs`
          WHERE `action` <> 'admin.search'
            AND (`targetEmail` LIKE ? ESCAPE '!'
              OR `adminEmail` LIKE ? ESCAPE '!'
              OR `action` LIKE ? ESCAPE '!')
          ORDER BY `createdAt` DESC
          LIMIT 5",
        [$like, $like, $like]
    );

    // Audit della ricerca (come prima: azione "admin.search", dettagli {q})
    admin_log($admin, null, 'system', 'admin.search', (string) json_encode(['q' => $q], JSON_UNESCAPED_UNICODE));

    return [
        'users'       => fmt_rows($users),
        'restaurants' => fmt_rows($restaurants),
        'logs'        => fmt_rows($logs),
    ];
});

// ─── Helper (prefisso ac_) ──────────────────────────────────────────────────

/** Pattern LIKE "contiene", con i caratteri speciali escapati (ESCAPE '!'). */
function ac_like(string $s): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s) . '%';
}

/**
 * Contatori dell'area admin + stato complessivo.
 *   red    → più di 10 login falliti negli ultimi 10 minuti
 *   yellow → più di 3 login falliti in 10 minuti, richieste pendenti
 *            o utenti con almeno 5 tentativi falliti
 *   green  → altrimenti
 */
function ac_stats(): array
{
    $tenMinAgo = now_db(-600);
    $oneHourAgo = now_db(-3600);
    $dayAgo = now_db(-86400);

    $u = db_row(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(`createdAt` >= ?), 0) AS new24h,
                COALESCE(SUM(`suspended` = 1), 0) AS suspended,
                COALESCE(SUM(`loginAttempts` >= 5), 0) AS highAttempts
           FROM `users`',
        [$dayAgo]
    );

    $l = db_row(
        'SELECT COALESCE(SUM(`success` = 0), 0) AS failHour,
                COALESCE(SUM(`success` = 1), 0) AS okHour,
                COALESCE(SUM(`success` = 0 AND `createdAt` >= ?), 0) AS failTen,
                COALESCE(SUM(`success` = 1 AND `createdAt` >= ?), 0) AS okTen
           FROM `login_events`
          WHERE `createdAt` >= ?',
        [$tenMinAgo, $tenMinAgo, $oneHourAgo]
    );

    $r = db_row(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(`createdAt` >= ?), 0) AS new24h
           FROM `restaurants`',
        [$dayAgo]
    );

    $pending = (int) db_val("SELECT COUNT(*) FROM `locale_requests` WHERE `status` = 'pending'");

    $highAttempts = (int) ($u['highAttempts'] ?? 0);
    $failTen = (int) ($l['failTen'] ?? 0);

    $status = 'green';
    if ($failTen > 10) {
        $status = 'red';
    } elseif ($failTen > 3 || $pending > 0 || $highAttempts > 0) {
        $status = 'yellow';
    }

    return [
        'totalUsers'            => (int) ($u['total'] ?? 0),
        'newUsers24h'           => (int) ($u['new24h'] ?? 0),
        'suspendedCount'        => (int) ($u['suspended'] ?? 0),
        'pendingRequests'       => $pending,
        'failedLoginsLastHour'  => (int) ($l['failHour'] ?? 0),
        'successLoginsLastHour' => (int) ($l['okHour'] ?? 0),
        'failedLoginsTenMin'    => $failTen,
        'successLoginsTenMin'   => (int) ($l['okTen'] ?? 0),
        'usersHighAttempts'     => $highAttempts,
        'totalRestaurants'      => (int) ($r['total'] ?? 0),
        'newRestaurants24h'     => (int) ($r['new24h'] ?? 0),
        'systemStatus'          => $status,
        'timestamp'             => iso(now_db()),
    ];
}
