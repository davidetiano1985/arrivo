<?php
/**
 * Pannello gestore (/ristorante): il gestore legge e modifica il proprio locale.
 * Porting di frontend/src/app/ristorante/page.tsx + actions.ts (Server Action).
 * Ruoli ammessi: gestore_locale, super_admin.
 */
declare(strict_types=1);

const GS_ROLES = ['gestore_locale', 'super_admin'];

// GET /api/gestore/locale → { ristorante: {...} | null }
route_get('/gestore/locale', function (): array {
    $u = require_role(GS_ROLES);
    $r = db_row(
        'SELECT * FROM `restaurants` WHERE `ownerId` = ? ORDER BY `createdAt` ASC LIMIT 1',
        [$u['id']]
    );
    return ['ristorante' => $r === null ? null : gs_fmt($r)];
});

// POST /api/gestore/locale/{id}  { nome, tipo, citta, indirizzo, telefono, email }
//   → { ok: true, ristorante: {...} }
route_post('/gestore/locale/{id}', function (array $p): array {
    $u = require_role(GS_ROLES);

    $nome = in_str('nome', 100);
    $citta = in_str('citta', 100);
    if ($nome === '') {
        fail('Il nome del locale è obbligatorio.');
    }
    if ($citta === '') {
        fail('La città è obbligatoria.');
    }

    $email = in_str('email');
    if ($email !== '' && (str_len($email) > 191 || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $email))) {
        fail('Formato email non valido.');
    }

    $id = (string) ($p['id'] ?? '');
    $r = $id !== '' ? db_row('SELECT * FROM `restaurants` WHERE `id` = ?', [$id]) : null;
    if ($r === null) {
        fail('Locale non trovato.', 404);
    }
    if ($u['role'] !== 'super_admin' && (string) $r['ownerId'] !== (string) $u['id']) {
        fail('Non autorizzato.', 403);
    }

    $tipo = in_str('tipo', 100);
    $indirizzo = in_str('indirizzo', 255);
    $telefono = in_str('telefono', 50);

    db_update('restaurants', $r['id'], [
        'name'      => $nome,
        'tipo'      => $tipo !== '' ? $tipo : null,
        'city'      => $citta,
        'address'   => $indirizzo !== '' ? $indirizzo : null,
        'phone'     => $telefono !== '' ? $telefono : null,
        'email'     => $email !== '' ? $email : null,
        'updatedAt' => now_db(),
    ]);

    $aggiornato = db_row('SELECT * FROM `restaurants` WHERE `id` = ?', [$r['id']]);
    return ['ok' => true, 'ristorante' => gs_fmt($aggiornato ?? $r)];
});

// ─── Helper (prefisso gs_) ──────────────────────────────────────────────────

/** Campi del locale per il pannello gestore. */
function gs_fmt(array $r): array
{
    return fmt_row([
        'id'          => $r['id'],
        'name'        => $r['name'],
        'slug'        => $r['slug'],
        'tipo'        => $r['tipo'],
        'description' => $r['description'],
        'address'     => $r['address'],
        'city'        => $r['city'],
        'zip'         => $r['zip'],
        'phone'       => $r['phone'],
        'email'       => $r['email'],
        'hours'       => $r['hours'],
        'status'      => $r['status'],
        'createdAt'   => $r['createdAt'],
        'updatedAt'   => $r['updatedAt'],
    ]);
}
