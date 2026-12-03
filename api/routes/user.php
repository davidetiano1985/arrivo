<?php
/**
 * Area personale dell'utente loggato: nome/cognome, completamento profilo, password.
 * Ogni endpoint agisce solo sull'utente della sessione (mai su un id passato dal client).
 */
declare(strict_types=1);

// Pagina /profilo: nome obbligatorio, cognome facoltativo (max 50 caratteri)
route_post('/user/profile', function (): array {
    $u = require_user();
    $nome = str_cut(in_str('firstName'), 50);
    $cognome = str_cut(in_str('lastName'), 50);
    if ($nome === '') {
        fail('Il nome è obbligatorio.');
    }
    db_update('users', $u['id'], [
        'firstName'         => $nome,
        'lastName'          => $cognome !== '' ? $cognome : null,
        'name'              => trim($nome . ' ' . $cognome),
        'profileIncomplete' => false,
        'updatedAt'         => now_db(),
    ]);
    return ['ok' => true, 'user' => fmt_session_user(user_by_id($u['id']))];
});

// /completa-profilo e finestra CompleteProfileGuard: nome e cognome obbligatori
route_post('/user/complete-profile', function (): array {
    $u = require_user();
    $first = in_str('firstName');
    $last = in_str('lastName');
    if ($first === '') {
        fail('Il nome è obbligatorio');
    }
    if ($last === '') {
        fail('Il cognome è obbligatorio');
    }
    if (str_len($first) > 50) {
        fail('Nome troppo lungo (max 50 caratteri)');
    }
    if (str_len($last) > 50) {
        fail('Cognome troppo lungo (max 50 caratteri)');
    }
    db_update('users', $u['id'], [
        'firstName'         => $first,
        'lastName'          => $last,
        'name'              => $first . ' ' . $last,
        'profileIncomplete' => false,
        'updatedAt'         => now_db(),
    ]);
    return ['ok' => true, 'user' => fmt_session_user(user_by_id($u['id']))];
});

route_post('/user/password', function (): array {
    $u = require_user();
    rate_limit('change-password', 10, 15 * 60);

    $current = in_raw('currentPassword');
    $new = in_raw('newPassword');
    $confirm = in_raw('confirmPassword');

    if ($new === '' || strlen($new) < 8) {
        fail('La nuova password deve essere di almeno 8 caratteri.');
    }
    if ($new !== $confirm) {
        fail('Le password non coincidono.');
    }
    if (empty($u['password'])) {
        fail('Hai effettuato l\'accesso con Google: non puoi impostare una password da qui.');
    }
    if (!check_password($current, $u['password'])) {
        fail('Password attuale non corretta.');
    }
    db_update('users', $u['id'], [
        'password'  => hash_password($new),
        'updatedAt' => now_db(),
    ]);
    return ['ok' => true];
});
