<?php
/**
 * Area admin — locali: elenco con filtri, dettaglio, creazione, modifica.
 * Porta in PHP la logica di frontend/src/app/admin/ristoranti/actions.ts.
 * Tutti gli endpoint richiedono super_admin.
 */
declare(strict_types=1);

const AR_STATUSES = ['pending', 'approved', 'rejected'];
const AR_PER_PAGE = 25;

// ─── Elenco locali ──────────────────────────────────────────────────────────
// GET /api/admin/restaurants?status=pending&search=milano&cursor=<id>
// Paginazione a cursore (25 per pagina), ordinati dal più recente.
route_get('/admin/restaurants', function (): array {
    require_super_admin();

    $status = q_str('status', 20);
    $search = q_str('search', 100);
    $cursor = q_str('cursor', 40);

    $where = [];
    $params = [];
    if (in_array($status, AR_STATUSES, true)) {
        $where[] = 'r.`status` = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $like = ar_like($search);
        $where[] = "(r.`name` LIKE ? ESCAPE '!' OR r.`email` LIKE ? ESCAPE '!' OR r.`city` LIKE ? ESCAPE '!')";
        array_push($params, $like, $like, $like);
    }

    $total = (int) db_val(
        'SELECT COUNT(*) FROM `restaurants` r' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
        $params
    );

    if ($cursor !== '') {
        $c = db_row('SELECT `id`, `createdAt` FROM `restaurants` WHERE `id` = ?', [$cursor]);
        if ($c !== null) {
            $where[] = '(r.`createdAt` < ? OR (r.`createdAt` = ? AND r.`id` < ?))';
            array_push($params, $c['createdAt'], $c['createdAt'], $c['id']);
        }
    }
    $params[] = AR_PER_PAGE + 1;

    $rows = db_rows(
        'SELECT r.`id`, r.`name`, r.`slug`, r.`city`, r.`tipo`, r.`email`, r.`phone`, r.`status`,
                r.`createdAt`, r.`ownerId`,
                u.`email` AS oEmail, u.`firstName` AS oFirstName, u.`lastName` AS oLastName
           FROM `restaurants` r
           LEFT JOIN `users` u ON u.`id` = r.`ownerId`'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY r.`createdAt` DESC, r.`id` DESC LIMIT ?',
        $params
    );

    $hasNext = count($rows) > AR_PER_PAGE;
    if ($hasNext) {
        $rows = array_slice($rows, 0, AR_PER_PAGE);
    }

    return [
        'restaurants' => array_map('ar_fmt', $rows),
        'total'       => $total,
        'perPage'     => AR_PER_PAGE,
        'nextCursor'  => $hasNext ? (string) $rows[count($rows) - 1]['id'] : null,
    ];
});

// ─── Utenti assegnabili come proprietario (select del form) ─────────────────
// GET /api/admin/restaurants/owners — registrata PRIMA di /admin/restaurants/{id}
route_get('/admin/restaurants/owners', function (): array {
    require_super_admin();
    return ['gestori' => ar_gestori(null)];
});

// ─── Dettaglio locale ───────────────────────────────────────────────────────
// GET /api/admin/restaurants/{id}
route_get('/admin/restaurants/{id}', function (array $p): array {
    require_super_admin();

    $r = db_row(
        'SELECT r.*, u.`email` AS oEmail, u.`firstName` AS oFirstName, u.`lastName` AS oLastName
           FROM `restaurants` r
           LEFT JOIN `users` u ON u.`id` = r.`ownerId`
          WHERE r.`id` = ?',
        [(string) $p['id']]
    );
    if ($r === null) {
        fail('Locale non trovato', 404);
    }

    $ownerId = isset($r['ownerId']) ? (string) $r['ownerId'] : null;
    return [
        'restaurant' => ar_fmt($r),
        'gestori'    => ar_gestori($ownerId),
    ];
});

// ─── Crea locale ────────────────────────────────────────────────────────────
// POST /api/admin/restaurants  { name, tipo, address, city, zip, phone, email,
//                                description, hours, status, ownerId }
route_post('/admin/restaurants', function (): array {
    $admin = require_super_admin();
    $d = ar_input();

    $id = new_id();
    $now = now_db();
    $slug = ar_unique_slug($d['name']);

    try {
        db_insert('restaurants', array_merge($d, [
            'id'        => $id,
            'slug'      => $slug,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]));
    } catch (PDOException $e) {
        // slug creato nello stesso istante da un'altra richiesta
        if ((string) $e->getCode() === '23000') {
            fail('Impossibile creare il locale: riprova.', 409);
        }
        throw $e;
    }

    admin_log(
        $admin,
        $id,
        str_cut($d['email'] !== null ? $d['email'] : $d['name'], 191),
        'CREATE_LOCALE',
        '"' . $d['name'] . '" — stato: ' . $d['status'] . ($d['ownerId'] !== null ? ' — owner: ' . $d['ownerId'] : '')
    );

    return ['ok' => true, 'id' => $id, 'slug' => $slug];
});

// ─── Aggiorna locale ────────────────────────────────────────────────────────
// POST /api/admin/restaurants/{id}  (stessi campi della creazione; lo slug non cambia)
route_post('/admin/restaurants/{id}', function (array $p): array {
    $admin = require_super_admin();
    $d = ar_input();

    $id = (string) $p['id'];
    $existing = db_row('SELECT `id`, `name` FROM `restaurants` WHERE `id` = ?', [$id]);
    if ($existing === null) {
        fail('Locale non trovato', 404);
    }

    $d['updatedAt'] = now_db();
    db_update('restaurants', $id, $d);

    admin_log(
        $admin,
        $id,
        str_cut($d['email'] !== null ? $d['email'] : $d['name'], 191),
        'EDIT_LOCALE',
        '"' . $existing['name'] . '" → "' . $d['name'] . '" — stato: ' . $d['status']
    );

    return ['ok' => true];
});

// ─── Helper (prefisso ar_) ──────────────────────────────────────────────────

/** Pattern LIKE "contiene", con i caratteri speciali escapati (ESCAPE '!'). */
function ar_like(string $s): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s) . '%';
}

/** Campo opzionale: stringa vuota → null. */
function ar_null(string $v): ?string
{
    return $v === '' ? null : $v;
}

/**
 * Campi del form locale dal corpo della richiesta, validati.
 * @return array<string, string|null>
 */
function ar_input(): array
{
    $name = in_str('name', 200);
    if ($name === '') {
        fail('Il nome del locale è obbligatorio');
    }

    $status = in_str('status', 20);
    if ($status === '') {
        $status = 'pending';
    }
    if (!in_array($status, AR_STATUSES, true)) {
        fail('Stato non valido.');
    }

    $email = mb_strtolower(in_str('email', 191), 'UTF-8');
    if ($email !== '' && !valid_email($email)) {
        fail('Email non valida.');
    }

    $ownerId = in_str('ownerId', 40);
    if ($ownerId !== '' && db_val('SELECT 1 FROM `users` WHERE `id` = ?', [$ownerId]) === null) {
        fail('Proprietario non trovato.');
    }

    return [
        'name'        => $name,
        'tipo'        => ar_null(in_str('tipo', 100)),
        'address'     => ar_null(in_str('address', 255)),
        'city'        => ar_null(in_str('city', 100)),
        'zip'         => ar_null(in_str('zip', 20)),
        'phone'       => ar_null(in_str('phone', 50)),
        'email'       => ar_null($email),
        'description' => ar_null(in_str('description', 5000)),
        'hours'       => ar_null(in_str('hours', 2000)),
        'status'      => $status,
        'ownerId'     => ar_null($ownerId),
    ];
}

/**
 * Slug unico per un nuovo locale: "nome", poi "nome-1", "nome-2", …
 * (stessa sequenza del vecchio creaLocale).
 */
function ar_unique_slug(string $name): string
{
    $base = trim(substr(slugify($name), 0, 150), '-');
    if ($base === '') {
        $base = 'locale';
    }
    $slug = $base;
    $attempt = 1;
    while (db_val('SELECT 1 FROM `restaurants` WHERE `slug` = ?', [$slug]) !== null) {
        if ($attempt > 500) {
            return $base . '-' . substr(new_id(), 1, 8);
        }
        $slug = $base . '-' . $attempt;
        $attempt++;
    }
    return $slug;
}

/** Riga locale (+ colonne oEmail/oFirstName/oLastName del join) → JSON con "owner". */
function ar_fmt(array $r): array
{
    $owner = null;
    if (isset($r['ownerId'], $r['oEmail'])) {
        $owner = [
            'id'        => (string) $r['ownerId'],
            'email'     => (string) $r['oEmail'],
            'firstName' => $r['oFirstName'] ?? null,
            'lastName'  => $r['oLastName'] ?? null,
        ];
    }
    unset($r['oEmail'], $r['oFirstName'], $r['oLastName']);
    $r = fmt_row($r);
    $r['owner'] = $owner;
    return $r;
}

/**
 * Utenti selezionabili come proprietario (gestore_locale e manager, i 200 più recenti).
 * Se il locale ha già un proprietario fuori da questo elenco lo aggiunge,
 * così salvando il form non viene tolto per sbaglio.
 */
function ar_gestori(?string $currentOwnerId): array
{
    $rows = db_rows(
        "SELECT `id`, `email`, `firstName`, `lastName`, `role`
           FROM `users`
          WHERE `role` IN ('gestore_locale', 'manager')
          ORDER BY `createdAt` DESC
          LIMIT 200"
    );
    if ($currentOwnerId !== null && $currentOwnerId !== '') {
        $found = false;
        foreach ($rows as $row) {
            if ($row['id'] === $currentOwnerId) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $owner = db_row(
                'SELECT `id`, `email`, `firstName`, `lastName`, `role` FROM `users` WHERE `id` = ?',
                [$currentOwnerId]
            );
            if ($owner !== null) {
                $rows[] = $owner;
            }
        }
    }
    return $rows;
}
