<?php
/**
 * Area admin — richieste di registrazione dei locali (approva / rifiuta).
 * Porta in PHP la logica di frontend/src/app/admin/richieste/actions.ts.
 * Tutti gli endpoint richiedono super_admin.
 */
declare(strict_types=1);

const AQ_STATUSES = ['pending', 'approved', 'rejected'];

// ─── Elenco richieste ───────────────────────────────────────────────────────
// GET /api/admin/requests?status=pending   (status opzionale; senza → tutte)
// counts sono sempre calcolati su tutte le richieste.
route_get('/admin/requests', function (): array {
    require_super_admin();

    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    foreach (db_rows('SELECT `status`, COUNT(*) AS n FROM `locale_requests` GROUP BY `status`') as $row) {
        $counts[(string) $row['status']] = (int) $row['n'];
    }

    $status = q_str('status', 20);
    if (in_array($status, AQ_STATUSES, true)) {
        $rows = db_rows(
            'SELECT * FROM `locale_requests` WHERE `status` = ? ORDER BY `createdAt` DESC LIMIT 1000',
            [$status]
        );
    } else {
        $rows = db_rows('SELECT * FROM `locale_requests` ORDER BY `createdAt` DESC LIMIT 1000');
    }

    return ['requests' => fmt_rows($rows), 'counts' => $counts];
});

// ─── Approva ────────────────────────────────────────────────────────────────
// POST /api/admin/requests/{id}/approve
// In un'unica transazione: crea il locale (approved, slug unico), segna la
// richiesta come approved e promuove a gestore_locale l'utente con quella email.
route_post('/admin/requests/{id}/approve', function (array $p): array {
    $admin = require_super_admin();
    $id = (string) $p['id'];

    $res = db_tx(function () use ($id): array {
        // FOR UPDATE: due approvazioni contemporanee non creano due locali
        $r = db_row('SELECT * FROM `locale_requests` WHERE `id` = ? FOR UPDATE', [$id]);
        if ($r === null) {
            fail('Richiesta non trovata.', 404);
        }
        if ($r['status'] !== 'pending') {
            fail('Richiesta già elaborata.', 409);
        }

        $utente = user_by_email((string) $r['email']);
        $slug = aq_unique_slug((string) $r['nome']);
        $restaurantId = new_id();
        $now = now_db();

        db_insert('restaurants', [
            'id'        => $restaurantId,
            'name'      => $r['nome'],
            'slug'      => $slug,
            'tipo'      => ($r['tipo'] ?? '') !== '' ? $r['tipo'] : null,
            'city'      => $r['citta'],
            'phone'     => ($r['telefono'] ?? '') !== '' ? $r['telefono'] : null,
            'email'     => $r['email'],
            'status'    => 'approved',
            'ownerId'   => $utente !== null ? $utente['id'] : null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);

        db_exec(
            'UPDATE `locale_requests` SET `status` = ?, `updatedAt` = ? WHERE `id` = ?',
            ['approved', $now, $id]
        );

        // Promozione a gestore_locale (un super_admin non viene mai declassato)
        $promosso = false;
        if ($utente !== null && $utente['role'] !== 'super_admin') {
            db_exec(
                'UPDATE `users` SET `role` = ?, `updatedAt` = ? WHERE `id` = ?',
                ['gestore_locale', $now, $utente['id']]
            );
            $promosso = true;
        }

        return [
            'richiesta'    => $r,
            'utente'       => $utente,
            'promosso'     => $promosso,
            'restaurantId' => $restaurantId,
            'slug'         => $slug,
        ];
    });

    $r = $res['richiesta'];
    $utente = $res['utente'];

    admin_log(
        $admin,
        $utente !== null ? (string) $utente['id'] : null,
        (string) $r['email'],
        'APPROVA_RICHIESTA',
        'Locale: ' . $r['nome'] . ' (' . $r['citta'] . ')' . ($res['promosso'] ? ' — Utente promosso a gestore_locale' : '')
    );

    try {
        send_request_approved_email((string) $r['email'], (string) $r['nome']);
    } catch (Throwable $e) {
        // email non bloccante
        error_log('[arrivo-api] email approvazione fallita: ' . $e->getMessage());
    }

    return [
        'ok'           => true,
        'restaurantId' => $res['restaurantId'],
        'slug'         => $res['slug'],
        'promoted'     => $res['promosso'],
    ];
});

// ─── Rifiuta ────────────────────────────────────────────────────────────────
// POST /api/admin/requests/{id}/reject  { nota?: string }
route_post('/admin/requests/{id}/reject', function (array $p): array {
    $admin = require_super_admin();
    $id = (string) $p['id'];
    $nota = in_str('nota', 1000);

    $r = db_row('SELECT * FROM `locale_requests` WHERE `id` = ?', [$id]);
    if ($r === null) {
        fail('Richiesta non trovata.', 404);
    }
    if ($r['status'] !== 'pending') {
        fail('Richiesta già elaborata.', 409);
    }

    // condizione su status: due rifiuti/approvazioni contemporanei non si sovrascrivono
    $changed = db_exec(
        'UPDATE `locale_requests` SET `status` = ?, `note` = ?, `updatedAt` = ? WHERE `id` = ? AND `status` = ?',
        ['rejected', $nota !== '' ? $nota : null, now_db(), $id, 'pending']
    );
    if ($changed === 0) {
        fail('Richiesta già elaborata.', 409);
    }

    admin_log(
        $admin,
        null,
        (string) $r['email'],
        'RIFIUTA_RICHIESTA',
        'Locale: ' . $r['nome'] . ' (' . $r['citta'] . ')' . ($nota !== '' ? ' — Nota: ' . $nota : '')
    );

    try {
        send_request_rejected_email((string) $r['email'], (string) $r['nome'], $nota);
    } catch (Throwable $e) {
        // email non bloccante
        error_log('[arrivo-api] email rifiuto fallita: ' . $e->getMessage());
    }

    return ['ok' => true];
});

// ─── Helper (prefisso aq_) ──────────────────────────────────────────────────

/**
 * Slug unico per il locale creato dall'approvazione: "nome", poi "nome-2" … "nome-50",
 * infine "nome-<timestamp>" (stessa sequenza del vecchio approvaRichiesta).
 */
function aq_unique_slug(string $name): string
{
    $slug = trim(substr(slugify($name), 0, 150), '-');
    if ($slug === '') {
        $slug = 'locale';
    }
    if (db_val('SELECT 1 FROM `restaurants` WHERE `slug` = ?', [$slug]) === null) {
        return $slug;
    }
    for ($i = 2; $i <= 50; $i++) {
        $candidate = $slug . '-' . $i;
        if (db_val('SELECT 1 FROM `restaurants` WHERE `slug` = ?', [$candidate]) === null) {
            return $candidate;
        }
    }
    return $slug . '-' . (int) round(microtime(true) * 1000);
}
