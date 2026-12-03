<?php
/**
 * Richiesta di registrazione di un nuovo locale (form pubblico /registrati/locale).
 * Porting di frontend/src/app/registrati/locale/actions.ts (Server Action) +
 * rate limit del vecchio middleware (5 invii/ora per IP).
 */
declare(strict_types=1);

// POST /api/locale-requests  { nome, tipo, citta, email, telefono } → { ok: true }
route_post('/locale-requests', function (): array {
    rate_limit('locale-request', 5, 60 * 60);

    $nome = in_str('nome', 200);
    $tipo = in_str('tipo', 100);
    $citta = in_str('citta', 100);
    $email = mb_strtolower(in_str('email'), 'UTF-8');
    $telefono = in_str('telefono', 50);

    if ($nome === '' || $citta === '' || $email === '') {
        fail('Nome attività, città e email sono obbligatori.');
    }
    if (str_len($email) > 191 || !valid_email($email)) {
        fail('Formato email non valido.');
    }

    $esistente = db_val(
        "SELECT `id` FROM `locale_requests` WHERE `email` = ? AND `status` = 'pending' LIMIT 1",
        [$email]
    );
    if ($esistente !== null) {
        fail('Abbiamo già una richiesta con questa email. Ti risponderemo entro 48 ore.', 409);
    }

    $now = now_db();
    db_insert('locale_requests', [
        'id'        => new_id(),
        'nome'      => $nome,
        'tipo'      => $tipo !== '' ? $tipo : null,
        'citta'     => $citta,
        'email'     => $email,
        'telefono'  => $telefono !== '' ? $telefono : null,
        'status'    => 'pending',
        'note'      => null,
        'createdAt' => $now,
        'updatedAt' => $now,
    ]);

    // Notifica all'admin non bloccante: i dati sono già salvati nel DB
    try {
        send_admin_new_request_email([
            'nome'     => $nome,
            'tipo'     => $tipo,
            'citta'    => $citta,
            'email'    => $email,
            'telefono' => $telefono,
        ]);
    } catch (Throwable $e) {
        error_log('[arrivo-api] notifica nuova richiesta locale fallita: ' . $e->getMessage());
    }

    return ['ok' => true];
});
