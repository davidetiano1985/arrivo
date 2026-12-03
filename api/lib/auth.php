<?php
declare(strict_types=1);

/**
 * Sessioni su database (cookie HttpOnly "arrivo_session", 24 ore).
 * Niente sessioni PHP native: sull'hosting condiviso la cartella delle
 * sessioni è comune e la loro scadenza non è affidabile.
 *
 * Una sessione è valida solo se:
 *   - non è scaduta
 *   - l'utente non è sospeso
 *   - tokenVersion della sessione == tokenVersion dell'utente
 *     (sospensione / "forza logout" incrementano tokenVersion → logout immediato)
 */

const SESSION_COOKIE = 'arrivo_session';
const SESSION_TTL = 86400; // 24 ore

const ROLES = ['super_admin', 'gestore_locale', 'manager', 'staff', 'cliente'];

function set_session_cookie(string $value, int $expires): void
{
    setcookie(SESSION_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Utente della sessione corrente (riga DB completa) o null. Cache per richiesta. */
function session_user(): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $sid = hash('sha256', $token);
    $row = db_row(
        'SELECT s.`tokenVersion` AS sTokenVersion, s.`expiresAt` AS sExpiresAt, u.*
           FROM `sessions` s JOIN `users` u ON u.`id` = s.`userId`
          WHERE s.`id` = ?',
        [$sid]
    );
    if ($row === null) {
        return null;
    }
    if (is_past((string) $row['sExpiresAt'])
        || (int) $row['suspended'] === 1
        || (int) $row['sTokenVersion'] !== (int) $row['tokenVersion']) {
        db_exec('DELETE FROM `sessions` WHERE `id` = ?', [$sid]);
        return null;
    }
    unset($row['sTokenVersion'], $row['sExpiresAt']);
    $user = $row;
    return $user;
}

/** Crea la sessione per l'utente e imposta il cookie. */
function login_user(array $user): void
{
    $token = random_token(32);
    db_insert('sessions', [
        'id'           => hash('sha256', $token),
        'userId'       => $user['id'],
        'tokenVersion' => (int) $user['tokenVersion'],
        'createdAt'    => now_db(),
        'expiresAt'    => now_db(SESSION_TTL),
        'ipAddress'    => client_ip(),
    ]);
    set_session_cookie($token, time() + SESSION_TTL);

    // pulizia occasionale delle sessioni scadute
    if (random_int(1, 20) === 1) {
        db_exec('DELETE FROM `sessions` WHERE `expiresAt` < ?', [now_db()]);
    }
}

/** Chiude la sessione corrente. */
function logout_user(): void
{
    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    if (is_string($token) && $token !== '') {
        db_exec('DELETE FROM `sessions` WHERE `id` = ?', [hash('sha256', $token)]);
    }
    set_session_cookie('', time() - 3600);
}

/** Utente loggato o errore 401. */
function require_user(): array
{
    $u = session_user();
    if ($u === null) {
        fail('Non autenticato.', 401);
    }
    return $u;
}

/**
 * Utente loggato con uno dei ruoli indicati, altrimenti 401/403.
 * I 403 di utenti autenticati vengono registrati in admin_logs.
 */
function require_role(array $roles): array
{
    $u = require_user();
    if (!in_array($u['role'], $roles, true)) {
        try {
            db_insert('admin_logs', [
                'id'          => new_id(),
                'createdAt'   => now_db(),
                'adminId'     => $u['id'],
                'adminEmail'  => $u['email'],
                'targetId'    => null,
                'targetEmail' => $u['email'],
                'action'      => 'admin.access.denied',
                'details'     => json_encode([
                    'route'        => '/api/' . trim((string) ($_GET['__route'] ?? ''), '/'),
                    'requiredRole' => implode('|', $roles),
                    'actualRole'   => $u['role'],
                ]),
            ]);
        } catch (Throwable $e) {
            // il log non deve bloccare la risposta
        }
        fail('Accesso negato.', 403);
    }
    return $u;
}

function require_super_admin(): array
{
    return require_role(['super_admin']);
}

/** Scrive una voce immutabile nel registro admin_logs. Non blocca mai l'azione. */
function admin_log(array $admin, ?string $targetId, string $targetEmail, string $action, ?string $details = null): void
{
    try {
        db_insert('admin_logs', [
            'id'          => new_id(),
            'createdAt'   => now_db(),
            'adminId'     => $admin['id'] ?? null,
            'adminEmail'  => (string) ($admin['email'] ?? 'unknown'),
            'targetId'    => $targetId,
            'targetEmail' => $targetEmail,
            'action'      => $action,
            'details'     => $details,
        ]);
    } catch (Throwable $e) {
        error_log('[arrivo-api] admin_log fallito: ' . $e->getMessage());
    }
}

function user_by_id(string $id): ?array
{
    return db_row('SELECT * FROM `users` WHERE `id` = ?', [$id]);
}

function user_by_email(string $email): ?array
{
    return db_row('SELECT * FROM `users` WHERE `email` = ?', [mb_strtolower(trim($email), 'UTF-8')]);
}

function hash_password(string $plain): string
{
    return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
}

function check_password(string $plain, ?string $hash): bool
{
    if ($hash === null || $hash === '') {
        return false;
    }
    // compatibilità con hash bcryptjs ($2a$/$2b$)
    return password_verify($plain, $hash);
}

/**
 * L'email configurata come admin_email diventa super_admin.
 * Serve a creare il primo amministratore senza script di seed.
 */
function ensure_admin_role(array $user): array
{
    $adminEmail = mb_strtolower(trim((string) config('admin_email', '')), 'UTF-8');
    if ($adminEmail !== '' && $user['email'] === $adminEmail && $user['role'] !== 'super_admin' && !empty($user['emailVerified'])) {
        db_exec('UPDATE `users` SET `role` = ?, `updatedAt` = ? WHERE `id` = ?', ['super_admin', now_db(), $user['id']]);
        $user['role'] = 'super_admin';
    }
    return $user;
}

/** Registra un tentativo di login (storico accessi). */
function log_login_event(string $userId, bool $success, string $provider = 'credentials'): void
{
    try {
        db_insert('login_events', [
            'id'        => new_id(),
            'userId'    => $userId,
            'createdAt' => now_db(),
            'success'   => $success,
            'ipAddress' => client_ip(),
            'provider'  => $provider,
        ]);
    } catch (Throwable $e) {
        // non bloccante
    }
}

/** Pagina di destinazione dopo il login, in base al ruolo. */
function role_home(string $role): string
{
    if ($role === 'super_admin') {
        return '/admin';
    }
    if ($role === 'gestore_locale') {
        return '/ristorante';
    }
    return '/';
}
