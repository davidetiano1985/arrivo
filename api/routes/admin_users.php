<?php
declare(strict_types=1);

/**
 * Area admin "Utenti" e "Clienti" (solo super_admin).
 *
 * Porta lato PHP la logica che prima stava in:
 *   frontend/src/app/admin/users/actions.ts            (azioni)
 *   frontend/src/app/admin/users/page.tsx              (lista + filtri + contatori)
 *   frontend/src/app/admin/users/[id]/page.tsx         (dettaglio)
 *   frontend/src/app/admin/users/[id]/impersonate      (vista "come l'utente", sola lettura)
 *   frontend/src/app/admin/clienti/page.tsx            (lista clienti)
 *
 * Endpoint:
 *   GET  /admin/users                       lista (search, role, status, sort, order, perPage, cursor)
 *   POST /admin/users/create                crea utente + email per impostare la password
 *   GET  /admin/users/{id}                  dettaglio
 *   GET  /admin/users/{id}/impersonate      vista sola lettura (registra VIEW_AS_USER)
 *   POST /admin/users/{id}/role             { role }
 *   POST /admin/users/{id}/suspend          { suspended: bool }
 *   POST /admin/users/{id}/reset-password
 *   POST /admin/users/{id}/reset-attempts
 *   POST /admin/users/{id}/force-logout
 *   POST /admin/users/{id}/edit             { firstName, lastName, email, phone }
 *   POST /admin/users/{id}/delete
 *   GET  /admin/clienti                     lista clienti (search, status, cursor)
 */

const AU_PER_PAGE = [25, 50, 100];
const AU_SORT_FIELDS = ['numericId', 'firstName', 'lastName', 'email', 'role', 'createdAt', 'suspended'];
const AU_CLIENTI_PER_PAGE = 25;
const AU_RESET_TTL = 86400; // 24 ore

// ─── Helper ─────────────────────────────────────────────────────────────────

/** Utente destinatario dell'azione o 404. */
function au_target(string $id): array
{
    $u = user_by_id($id);
    if ($u === null) {
        fail('Utente non trovato', 404);
    }
    return $u;
}

/** Espressione SQL di ordinamento (whitelist: mai input diretto nella query). */
function au_sort_expr(string $field): string
{
    $map = [
        'numericId' => 'u.`numericId`',
        'firstName' => "COALESCE(u.`firstName`, '')",
        'lastName'  => "COALESCE(u.`lastName`, '')",
        'email'     => 'u.`email`',
        // stesso ordine dell'enum UserRole del vecchio schema
        'role'      => "FIELD(u.`role`, 'super_admin', 'gestore_locale', 'manager', 'staff', 'cliente')",
        'createdAt' => 'u.`createdAt`',
        'suspended' => 'u.`suspended`',
    ];
    return $map[$field] ?? $map['createdAt'];
}

/** Valore per LIKE "contiene" con carattere di escape '!'. */
function au_like(string $s): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s) . '%';
}

/** numericId cercato: "#123" oppure "123" (come la vecchia pagina). */
function au_numeric_search(string $search): ?int
{
    $digits = null;
    if (str_starts($search, '#')) {
        if (preg_match('/^\s*(\d+)/', substr($search, 1), $m)) {
            $digits = $m[1];
        }
    } elseif (preg_match('/^\d+$/', $search)) {
        $digits = $search;
    }
    if ($digits === null) {
        return null;
    }
    $digits = ltrim($digits, '0');
    if ($digits === '') {
        return 0;
    }
    if (strlen($digits) > 10) {
        return null;
    }
    $n = (int) $digits;
    return $n <= 2147483647 ? $n : null;
}

/**
 * WHERE comune a lista utenti e lista clienti.
 * @return array{0: string, 1: array<int, mixed>}
 */
function au_where(string $search, string $role, string $status): array
{
    $w = [];
    $p = [];
    if ($role !== '' && in_array($role, ROLES, true)) {
        $w[] = 'u.`role` = ?';
        $p[] = $role;
    }
    if ($status === 'attivo') {
        $w[] = 'u.`suspended` = 0';
    } elseif ($status === 'sospeso') {
        $w[] = 'u.`suspended` = 1';
    }
    if ($search !== '') {
        $like = au_like($search);
        $or = [];
        $num = au_numeric_search($search);
        if ($num !== null) {
            $or[] = 'u.`numericId` = ?';
            $p[] = $num;
        }
        $or[] = "u.`firstName` LIKE ? ESCAPE '!'";
        $or[] = "u.`lastName` LIKE ? ESCAPE '!'";
        $or[] = "u.`email` LIKE ? ESCAPE '!'";
        $p[] = $like;
        $p[] = $like;
        $p[] = $like;
        $w[] = '(' . implode(' OR ', $or) . ')';
    }
    return [$w ? implode(' AND ', $w) : '1 = 1', $p];
}

/** Cursore di paginazione dalla querystring (numericId dell'ultimo elemento) o null. */
function au_cursor(): ?int
{
    $c = q_int('cursor', 0, 0, 2147483647);
    return $c > 0 ? $c : null;
}

/**
 * Pagina "a cursore" come il vecchio cursor di Prisma: ordinamento per $sortExpr
 * e poi numericId; la pagina parte subito dopo l'utente con numericId = $cursor.
 * @return array{rows: array<int, array>, hasNextPage: bool, nextCursor: ?int}
 */
function au_page(string $select, string $where, array $params, string $sortExpr, string $order, int $perPage, ?int $cursor): array
{
    $dir = $order === 'asc' ? 'ASC' : 'DESC';
    $cmp = $order === 'asc' ? '>' : '<';
    if ($cursor !== null) {
        $cur = db_row('SELECT ' . $sortExpr . ' AS v FROM `users` u WHERE u.`numericId` = ?', [$cursor]);
        if ($cur !== null) {
            $where .= ' AND (' . $sortExpr . ' ' . $cmp . ' ? OR (' . $sortExpr . ' = ? AND u.`numericId` ' . $cmp . ' ?))';
            $params[] = $cur['v'];
            $params[] = $cur['v'];
            $params[] = $cursor;
        }
    }
    $params[] = $perPage + 1;
    $rows = db_rows(
        'SELECT ' . $select . ' FROM `users` u WHERE ' . $where
        . ' ORDER BY ' . $sortExpr . ' ' . $dir . ', u.`numericId` ' . $dir . ' LIMIT ?',
        $params
    );
    $hasNext = count($rows) > $perPage;
    if ($hasNext) {
        $rows = array_slice($rows, 0, $perPage);
    }
    $next = $hasNext && $rows ? (int) $rows[count($rows) - 1]['numericId'] : null;
    return ['rows' => $rows, 'hasNextPage' => $hasNext, 'nextCursor' => $next];
}

/** Colonne della lista (mai password: solo se è impostata). */
function au_list_select(bool $clienti): string
{
    $cols = "u.`id`, u.`numericId`, u.`firstName`, u.`lastName`, u.`email`, u.`phone`, u.`role`, u.`suspended`, u.`createdAt`,"
        . " (u.`password` IS NOT NULL AND u.`password` <> '') AS hasPassword";
    if ($clienti) {
        $cols .= ", u.`loginAttempts`,"
            . " EXISTS(SELECT 1 FROM `accounts` a WHERE a.`userId` = u.`id` AND a.`provider` = 'google') AS isGoogle";
    }
    return $cols;
}

function au_fmt_list_row(array $r): array
{
    $r = fmt_row($r);
    $r['hasPassword'] = (bool) (int) $r['hasPassword'];
    if (array_key_exists('isGoogle', $r)) {
        $r['isGoogle'] = (bool) (int) $r['isGoogle'];
    }
    return $r;
}

/** L'utente ha un account Google collegato. */
function au_is_google(string $userId): bool
{
    return db_val("SELECT 1 FROM `accounts` WHERE `userId` = ? AND `provider` = 'google' LIMIT 1", [$userId]) !== null;
}

/** Dati per dettaglio e vista "come utente". */
function au_user_payload(array $u, int $loginLimit, int $logLimit): array
{
    $loginEvents = db_rows(
        'SELECT `id`, `createdAt`, `success`, `ipAddress`, `provider`
           FROM `login_events` WHERE `userId` = ? ORDER BY `createdAt` DESC LIMIT ?',
        [$u['id'], $loginLimit]
    );
    $adminLogs = db_rows(
        'SELECT `id`, `createdAt`, `adminEmail`, `action`, `details`
           FROM `admin_logs` WHERE `targetId` = ? ORDER BY `createdAt` DESC LIMIT ?',
        [$u['id'], $logLimit]
    );
    $restaurants = db_rows(
        'SELECT `id`, `name`, `slug`, `city`, `status`
           FROM `restaurants` WHERE `ownerId` = ? ORDER BY `createdAt` ASC',
        [$u['id']]
    );
    return [
        'user'        => fmt_user($u),
        'isGoogle'    => au_is_google((string) $u['id']),
        'loginEvents' => fmt_rows($loginEvents),
        'adminLogs'   => fmt_rows($adminLogs),
        'restaurants' => $restaurants,
    ];
}

/** Errore MySQL di chiave duplicata (es. email già presente). */
function au_is_duplicate(PDOException $e): bool
{
    $info = $e->errorInfo;
    return (is_array($info) && isset($info[1]) && (int) $info[1] === 1062);
}

/** Invio email che non lancia mai: true solo se l'invio è riuscito. */
function au_try_mail(callable $send): bool
{
    try {
        return (bool) $send();
    } catch (Throwable $e) {
        error_log('[arrivo-api] invio email admin fallito: ' . $e->getMessage());
        return false;
    }
}

// ─── Lista utenti ───────────────────────────────────────────────────────────

route_get('/admin/users', function (array $p): array {
    require_super_admin();

    $perPage = q_int('perPage', 25, 1, 1000);
    if (!in_array($perPage, AU_PER_PAGE, true)) {
        $perPage = 25;
    }
    $search = q_str('search');
    $role = q_str('role', 30);
    $status = q_str('status', 20);
    $sort = q_str('sort', 30);
    if (!in_array($sort, AU_SORT_FIELDS, true)) {
        $sort = 'createdAt';
    }
    $order = q_str('order', 10) === 'asc' ? 'asc' : 'desc';

    list($where, $params) = au_where($search, $role, $status);

    $counts = db_row(
        'SELECT COUNT(*) AS totalAll,
                COALESCE(SUM(`suspended` = 0), 0) AS activeCount,
                COALESCE(SUM(`suspended` = 1), 0) AS suspendedCount
           FROM `users`'
    );
    $totalFiltered = (int) db_val('SELECT COUNT(*) FROM `users` u WHERE ' . $where, $params);

    $page = au_page(au_list_select(false), $where, $params, au_sort_expr($sort), $order, $perPage, au_cursor());

    return [
        'users'          => array_map('au_fmt_list_row', $page['rows']),
        'totalAll'       => (int) ($counts['totalAll'] ?? 0),
        'totalFiltered'  => $totalFiltered,
        'activeCount'    => (int) ($counts['activeCount'] ?? 0),
        'suspendedCount' => (int) ($counts['suspendedCount'] ?? 0),
        'perPage'        => $perPage,
        'hasNextPage'    => $page['hasNextPage'],
        'nextCursor'     => $page['nextCursor'],
    ];
});

// ─── Crea utente ────────────────────────────────────────────────────────────

route_post('/admin/users/create', function (array $p): array {
    $admin = require_super_admin();

    $firstName = in_str('firstName', 100);
    $lastName = in_str('lastName', 100);
    $email = mb_strtolower(in_str('email'), 'UTF-8');
    $phoneIn = in_str('phone', 50);
    $phone = $phoneIn !== '' ? $phoneIn : null;
    $role = array_key_exists('role', body()) ? in_str('role', 30) : 'cliente';

    if ($firstName === '' || $lastName === '' || $email === '') {
        fail('Nome, cognome ed email sono obbligatori', 400);
    }
    if (str_len($email) > 191 || !valid_email($email)) {
        fail('Formato email non valido', 400);
    }
    if (!in_array($role, ROLES, true)) {
        fail('Ruolo non valido', 400);
    }
    if (user_by_email($email) !== null) {
        fail('Email già registrata', 409);
    }

    $id = new_id();
    $token = random_token(32);
    $now = now_db();
    try {
        db_insert('users', [
            'id'                   => $id,
            'name'                 => str_cut($firstName . ' ' . $lastName, 200),
            'firstName'            => $firstName,
            'lastName'             => $lastName,
            'email'                => $email,
            'phone'                => $phone,
            'role'                 => $role,
            'emailVerified'        => null,
            'password'             => null,
            'passwordResetToken'   => $token,
            'passwordResetExpires' => now_db(AU_RESET_TTL),
            'createdAt'            => $now,
            'updatedAt'            => $now,
        ]);
    } catch (PDOException $e) {
        if (au_is_duplicate($e)) {
            fail('Email già registrata', 409);
        }
        throw $e;
    }

    // Se l'email non parte, elimina il record orfano così l'admin può riprovare pulito
    $sent = au_try_mail(function () use ($email, $token, $firstName) {
        return send_account_created_email($email, $token, $firstName);
    });
    if (!$sent) {
        db_exec('DELETE FROM `users` WHERE `id` = ?', [$id]);
        fail('Account creato ma email di attivazione non inviata. Verifica le credenziali SMTP e riprova.', 500);
    }

    admin_log($admin, $id, $email, 'CREATE_USER', $firstName . ' ' . $lastName . ' — ruolo: ' . $role);

    return ['ok' => true, 'id' => $id];
});

// ─── Dettaglio ──────────────────────────────────────────────────────────────

route_get('/admin/users/{id}', function (array $p): array {
    $admin = require_super_admin();
    $u = au_target($p['id']);
    $data = au_user_payload($u, 20, 30);
    $data['isSelf'] = $u['id'] === $admin['id'];
    return $data;
});

// ─── Vista "come l'utente" (sola lettura, nessun cambio di sessione) ────────

route_get('/admin/users/{id}/impersonate', function (array $p): array {
    $admin = require_super_admin();
    $u = au_target($p['id']);
    $data = au_user_payload($u, 10, 10);

    admin_log($admin, $u['id'], $u['email'], 'VIEW_AS_USER', 'Visualizzazione profilo come utente (sola lettura)');

    $data['adminEmail'] = (string) $admin['email'];
    return $data;
});

// ─── Cambio ruolo ───────────────────────────────────────────────────────────

route_post('/admin/users/{id}/role', function (array $p): array {
    $admin = require_super_admin();
    $role = in_str('role', 30);

    if (!in_array($role, ROLES, true)) {
        fail('Ruolo non valido', 400);
    }
    if ($p['id'] === $admin['id'] && $role !== 'super_admin') {
        fail('Non puoi togliere il ruolo super_admin a te stesso', 400);
    }
    $target = au_target($p['id']);

    db_exec('UPDATE `users` SET `role` = ?, `updatedAt` = ? WHERE `id` = ?', [$role, now_db(), $target['id']]);

    admin_log($admin, $target['id'], $target['email'], 'ROLE_CHANGE', $target['role'] . ' → ' . $role);

    return ['ok' => true];
});

// ─── Sospendi / riattiva ────────────────────────────────────────────────────

route_post('/admin/users/{id}/suspend', function (array $p): array {
    $admin = require_super_admin();
    if (!array_key_exists('suspended', body())) {
        fail('Richiesta non valida', 400);
    }
    $sospendi = in_bool('suspended');

    if ($sospendi && $p['id'] === $admin['id']) {
        fail('Non puoi sospendere te stesso', 400);
    }
    $target = au_target($p['id']);

    if ($sospendi) {
        // tokenVersion + 1 → tutte le sessioni attive dell'utente smettono subito di valere.
        // La riattivazione NON lo riporta indietro: l'utente deve rifare il login.
        db_exec(
            'UPDATE `users` SET `suspended` = 1, `tokenVersion` = `tokenVersion` + 1, `updatedAt` = ? WHERE `id` = ?',
            [now_db(), $target['id']]
        );
    } else {
        db_exec('UPDATE `users` SET `suspended` = 0, `updatedAt` = ? WHERE `id` = ?', [now_db(), $target['id']]);
    }

    admin_log($admin, $target['id'], $target['email'], $sospendi ? 'SUSPEND' : 'UNSUSPEND');

    return ['ok' => true];
});

// ─── Reset password (email con link) ────────────────────────────────────────

route_post('/admin/users/{id}/reset-password', function (array $p): array {
    $admin = require_super_admin();
    $target = au_target($p['id']);

    if ((string) ($target['password'] ?? '') === '') {
        fail('Questo utente usa solo Google OAuth e non ha una password da reimpostare', 400);
    }

    $token = random_token(32);
    db_exec(
        'UPDATE `users` SET `passwordResetToken` = ?, `passwordResetExpires` = ?, `updatedAt` = ? WHERE `id` = ?',
        [$token, now_db(AU_RESET_TTL), now_db(), $target['id']]
    );

    $email = (string) $target['email'];
    $firstName = (string) ($target['firstName'] ?? '');
    $sent = au_try_mail(function () use ($email, $token, $firstName) {
        return send_password_reset_email($email, $token, $firstName);
    });
    if (!$sent) {
        fail('Email di reset non inviata. Riprova tra qualche minuto.', 500);
    }

    admin_log($admin, $target['id'], $target['email'], 'RESET_PASSWORD', 'Email di reset inviata');

    return ['ok' => true];
});

// ─── Reset tentativi di login ───────────────────────────────────────────────

route_post('/admin/users/{id}/reset-attempts', function (array $p): array {
    $admin = require_super_admin();
    $target = au_target($p['id']);

    db_exec('UPDATE `users` SET `loginAttempts` = 0, `updatedAt` = ? WHERE `id` = ?', [now_db(), $target['id']]);

    admin_log(
        $admin,
        $target['id'],
        $target['email'],
        'RESET_LOGIN_ATTEMPTS',
        'Tentativi azzerati (erano: ' . (int) $target['loginAttempts'] . ')'
    );

    return ['ok' => true];
});

// ─── Forza logout (senza sospendere) ────────────────────────────────────────

route_post('/admin/users/{id}/force-logout', function (array $p): array {
    $admin = require_super_admin();
    $target = au_target($p['id']);

    // tokenVersion + 1 → le sessioni esistenti dell'utente non valgono più
    db_exec(
        'UPDATE `users` SET `tokenVersion` = `tokenVersion` + 1, `updatedAt` = ? WHERE `id` = ?',
        [now_db(), $target['id']]
    );

    admin_log($admin, $target['id'], $target['email'], 'FORCE_LOGOUT', 'Sessioni invalidate — l\'utente è stato disconnesso subito');

    return ['ok' => true];
});

// ─── Modifica dati ──────────────────────────────────────────────────────────

route_post('/admin/users/{id}/edit', function (array $p): array {
    $admin = require_super_admin();

    $firstName = in_str('firstName', 100);
    $lastName = in_str('lastName', 100);
    $email = mb_strtolower(in_str('email'), 'UTF-8');
    $phoneIn = in_str('phone', 50);
    $phone = $phoneIn !== '' ? $phoneIn : null;

    if ($firstName === '' || $lastName === '') {
        fail('Nome e cognome sono obbligatori', 400);
    }
    if ($email === '') {
        fail('Email obbligatoria', 400);
    }
    if (str_len($email) > 191 || !valid_email($email)) {
        fail('Formato email non valido', 400);
    }

    $target = au_target($p['id']);

    if ($email !== $target['email']) {
        $conflict = db_val('SELECT `id` FROM `users` WHERE `email` = ? AND `id` <> ?', [$email, $target['id']]);
        if ($conflict !== null) {
            fail('Email già utilizzata da un altro account', 409);
        }
    }

    // Riepilogo modifiche per il registro admin
    $oldFirst = (string) ($target['firstName'] ?? '');
    $oldLast = (string) ($target['lastName'] ?? '');
    $oldPhone = $target['phone'] ?? null;
    $changes = [];
    if ($firstName !== $oldFirst) {
        $changes[] = 'nome: "' . $oldFirst . '" → "' . $firstName . '"';
    }
    if ($lastName !== $oldLast) {
        $changes[] = 'cognome: "' . $oldLast . '" → "' . $lastName . '"';
    }
    if ($email !== $target['email']) {
        $changes[] = 'email: "' . $target['email'] . '" → "' . $email . '"';
    }
    if ($phone !== $oldPhone) {
        $changes[] = 'telefono: "' . ($oldPhone ?? '—') . '" → "' . ($phone ?? '—') . '"';
    }

    if (!$changes) {
        return ['ok' => true, 'changed' => false];
    }

    try {
        db_update('users', (string) $target['id'], [
            'firstName' => $firstName,
            'lastName'  => $lastName,
            'name'      => str_cut($firstName . ' ' . $lastName, 200),
            'email'     => $email,
            'phone'     => $phone,
            'updatedAt' => now_db(),
        ]);
    } catch (PDOException $e) {
        if (au_is_duplicate($e)) {
            fail('Email già utilizzata da un altro account', 409);
        }
        throw $e;
    }

    admin_log($admin, $target['id'], $email, 'EDIT_USER', implode(' | ', $changes));

    return ['ok' => true, 'changed' => true];
});

// ─── Elimina utente ─────────────────────────────────────────────────────────

route_post('/admin/users/{id}/delete', function (array $p): array {
    $admin = require_super_admin();
    if ($p['id'] === $admin['id']) {
        fail('Non puoi eliminare te stesso', 400);
    }
    $target = au_target($p['id']);

    // Log PRIMA dell'eliminazione
    $details = trim(
        (string) ($target['firstName'] ?? '') . ' ' . (string) ($target['lastName'] ?? '')
        . ' (' . $target['email'] . ') — ruolo: ' . $target['role']
    );
    admin_log($admin, $target['id'], $target['email'], 'DELETE_USER', $details);

    $targetId = (string) $target['id'];
    db_tx(function () use ($targetId) {
        // accounts, sessions, login_events: ON DELETE CASCADE; restaurants.ownerId: SET NULL
        db_exec('DELETE FROM `users` WHERE `id` = ?', [$targetId]);
        // come il vecchio schema (onDelete: SetNull) i log restano, senza riferimento all'utente
        db_exec('UPDATE `admin_logs` SET `targetId` = NULL WHERE `targetId` = ?', [$targetId]);
        db_exec('UPDATE `admin_logs` SET `adminId` = NULL WHERE `adminId` = ?', [$targetId]);
    });

    return ['ok' => true];
});

// ─── Lista clienti ──────────────────────────────────────────────────────────

route_get('/admin/clienti', function (array $p): array {
    require_super_admin();

    $search = q_str('search');
    $status = q_str('status', 20);

    list($where, $params) = au_where($search, 'cliente', $status);

    $total = (int) db_val('SELECT COUNT(*) FROM `users` u WHERE ' . $where, $params);
    $counts = db_row(
        "SELECT COALESCE(SUM(`suspended` = 0), 0) AS active,
                COALESCE(SUM(`suspended` = 1), 0) AS suspended
           FROM `users` WHERE `role` = 'cliente'"
    );

    $page = au_page(au_list_select(true), $where, $params, 'u.`createdAt`', 'desc', AU_CLIENTI_PER_PAGE, au_cursor());

    return [
        'clienti'     => array_map('au_fmt_list_row', $page['rows']),
        'total'       => $total,
        'active'      => (int) ($counts['active'] ?? 0),
        'suspended'   => (int) ($counts['suspended'] ?? 0),
        'perPage'     => AU_CLIENTI_PER_PAGE,
        'hasNextPage' => $page['hasNextPage'],
        'nextCursor'  => $page['nextCursor'],
    ];
});
