<?php
/**
 * Autenticazione: sessione corrente, login/logout, registrazione cliente,
 * verifica email, reset password, login con Google (OAuth 2.0).
 */
declare(strict_types=1);

const OAUTH_COOKIE = 'arrivo_oauth';

// ─── Stato servizio ─────────────────────────────────────────────────────────

route_get('/health', function (): array {
    $db = true;
    $out = [];
    try {
        db_val('SELECT 1');
    } catch (Throwable $e) {
        $db = false;
        // Solo il codice (es. connect:1045 = password errata, connect:2002 = host irraggiungibile)
        $out['dbError'] = $GLOBALS['__db_error'] ?? ('query:' . db_error_code($e));
    }
    return ['ok' => $db, 'db' => $db, 'time' => iso(now_db())] + $out;
});

// ─── Sessione ───────────────────────────────────────────────────────────────

route_get('/me', function (): array {
    return ['user' => fmt_session_user(session_user())];
});

route_get('/auth/providers', function (): array {
    return ['credentials' => true, 'google' => auth_google_enabled()];
});

// ─── Login / logout ─────────────────────────────────────────────────────────

route_post('/auth/login', function (): array {
    rate_limit('login', 10, 15 * 60);

    $generic = 'Email o password non corretti.';
    $email = mb_strtolower(in_str('email', 191), 'UTF-8');
    $password = in_raw('password');
    if ($email === '' || $password === '') {
        fail($generic, 401);
    }

    $u = user_by_email($email);
    // Blocchi non legati alla password: si registra il tentativo ma non si
    // incrementa loginAttempts (il contatore è solo per password sbagliate).
    if ($u === null || empty($u['password']) || empty($u['emailVerified'])) {
        if ($u !== null) {
            log_login_event($u['id'], false);
        }
        fail($generic, 401);
    }
    if ((int) $u['suspended'] === 1) {
        log_login_event($u['id'], false);
        fail($generic, 401);
    }
    if (!check_password($password, $u['password'])) {
        log_login_event($u['id'], false);
        db_exec('UPDATE `users` SET `loginAttempts` = `loginAttempts` + 1 WHERE `id` = ?', [$u['id']]);
        fail($generic, 401);
    }

    db_exec('UPDATE `users` SET `loginAttempts` = 0 WHERE `id` = ?', [$u['id']]);
    log_login_event($u['id'], true);
    $u = ensure_admin_role($u);
    login_user($u);

    return ['ok' => true, 'redirect' => role_home($u['role']), 'user' => fmt_session_user($u)];
});

route_post('/auth/logout', function (): array {
    logout_user();
    return ['ok' => true];
});

// ─── Registrazione cliente ──────────────────────────────────────────────────

route_post('/auth/register', function (): array {
    rate_limit('register', 8, 60 * 60);

    $firstName = in_str('nome', 100);
    $lastName = in_str('cognome', 100);
    $email = mb_strtolower(in_str('email', 191), 'UTF-8');
    $password = in_raw('password');
    $conferma = in_raw('conferma-password');

    if ($firstName === '' || $lastName === '' || $email === '' || $password === '') {
        fail('Tutti i campi sono obbligatori.');
    }
    if (!valid_email($email)) {
        fail('Formato email non valido.');
    }
    if (strlen($password) < 8) {
        fail('La password deve avere almeno 8 caratteri.');
    }
    if ($password !== $conferma) {
        fail('Le password non coincidono.');
    }

    $esistente = user_by_email($email);
    if ($esistente !== null) {
        // Account solo Google: mai inviare email di verifica
        if (empty($esistente['password'])) {
            fail('Questa email è già registrata tramite Google. Clicca "Accedi con Google" per entrare.');
        }
        // Account email/password non verificato: reinvia la verifica
        if (empty($esistente['emailVerified'])) {
            auth_send_verification($email, (string) ($esistente['firstName'] ?? ''));
            return ['ok' => true, 'redirect' => '/verifica-email'];
        }
        fail('Questa email è già registrata. Accedi con le tue credenziali.');
    }

    // Se c'è già un locale approvato con questa email, il ruolo iniziale è gestore_locale
    $ruolo = auth_initial_role($email);
    $now = now_db();
    db_insert('users', [
        'id'        => new_id(),
        'name'      => trim($firstName . ' ' . $lastName),
        'firstName' => $firstName,
        'lastName'  => $lastName,
        'email'     => $email,
        'password'  => hash_password($password),
        'role'      => $ruolo,
        'createdAt' => $now,
        'updatedAt' => $now,
    ]);

    auth_send_verification($email, $firstName);
    return ['ok' => true, 'redirect' => '/verifica-email'];
});

// Link dell'email di verifica (stesso URL del vecchio sito)
route_get('/auth/verify', function (): void {
    rate_limit('verify', 20, 60 * 60);

    $token = q_str('token', 100);
    if ($token === '') {
        redirect_to('/login');
    }
    $record = db_row('SELECT * FROM `verification_tokens` WHERE `token` = ?', [$token]);
    if ($record === null || is_past((string) $record['expires'])) {
        if ($record !== null) {
            db_exec('DELETE FROM `verification_tokens` WHERE `token` = ?', [$token]);
        }
        redirect_to('/registrati?errore=link-scaduto');
    }

    db_exec(
        'UPDATE `users` SET `emailVerified` = ?, `updatedAt` = ? WHERE `email` = ?',
        [now_db(), now_db(), $record['identifier']]
    );
    db_exec('DELETE FROM `verification_tokens` WHERE `token` = ?', [$token]);

    $u = user_by_email((string) $record['identifier']);
    if ($u !== null) {
        ensure_admin_role($u);
    }
    redirect_to('/email-verificata');
});

// ─── Reset password (link inviato dall'admin o account creato dall'admin) ───

route_post('/auth/reset-password', function (): array {
    rate_limit('reset', 20, 60 * 60);

    $token = in_str('token', 100);
    $password = in_raw('password');
    $conferma = in_raw('conferma');

    if ($token === '') {
        fail('Token mancante.');
    }
    if (strlen($password) < 8) {
        fail('La password deve avere almeno 8 caratteri.');
    }
    if ($password !== $conferma) {
        fail('Le password non coincidono.');
    }

    $u = db_row('SELECT `id`, `passwordResetExpires` FROM `users` WHERE `passwordResetToken` = ?', [$token]);
    if ($u === null) {
        fail('Link non valido o già utilizzato.');
    }
    if (is_past($u['passwordResetExpires'] === null ? null : (string) $u['passwordResetExpires'])) {
        fail('Il link è scaduto. Richiedine uno nuovo.');
    }

    $now = now_db();
    db_update('users', $u['id'], [
        'password'             => hash_password($password),
        'emailVerified'        => $now,
        'passwordResetToken'   => null,
        'passwordResetExpires' => null,
        'loginAttempts'        => 0,
        'updatedAt'            => $now,
    ]);
    // Password nuova → le sessioni aperte con quella vecchia non valgono più
    db_exec('DELETE FROM `sessions` WHERE `userId` = ?', [$u['id']]);
    db_exec('DELETE FROM `verification_tokens` WHERE `expires` < ?', [$now]);

    return ['ok' => true, 'redirect' => '/login?reset=1'];
});

// ─── Google OAuth ───────────────────────────────────────────────────────────

route_get('/auth/google', function (): void {
    if (!auth_google_enabled()) {
        redirect_to('/login?error=OAuthSignin');
    }
    $callbackUrl = safe_path(q_str('callbackUrl', 300), '/');
    $state = random_token(16);
    setcookie(OAUTH_COOKIE, $state . '|' . auth_b64url($callbackUrl), [
        'expires'  => time() + 600,
        'path'     => '/api/auth',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $params = http_build_query([
        'client_id'     => (string) config('google.client_id'),
        'redirect_uri'  => auth_google_redirect_uri(),
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'consent',
        'access_type'   => 'online',
    ]);
    header('Cache-Control: no-store, max-age=0');
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params, true, 302);
    exit;
});

// Callback da registrare in Google Cloud: https://www.arrivoapp.it/api/auth/callback/google
route_get('/auth/callback/google', function (): void {
    $cookie = (string) ($_COOKIE[OAUTH_COOKIE] ?? '');
    setcookie(OAUTH_COOKIE, '', ['expires' => time() - 3600, 'path' => '/api/auth', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);

    if (!auth_google_enabled()) {
        redirect_to('/auth/error?error=OAuthSignin');
    }
    if (q_str('error', 100) !== '') {
        redirect_to('/auth/error?error=AccessDenied');
    }

    $parts = explode('|', $cookie, 2);
    $expected = $parts[0] ?? '';
    $state = q_str('state', 100);
    if ($expected === '' || $state === '' || !hash_equals($expected, $state)) {
        redirect_to('/auth/error?error=OAuthCallbackError');
    }
    $callbackUrl = safe_path(auth_b64url_decode($parts[1] ?? ''), '/');

    $code = q_str('code', 2000);
    if ($code === '') {
        redirect_to('/auth/error?error=OAuthCallbackError');
    }

    $tokens = auth_http_json('POST', 'https://oauth2.googleapis.com/token', [
        'code'          => $code,
        'client_id'     => (string) config('google.client_id'),
        'client_secret' => (string) config('google.client_secret'),
        'redirect_uri'  => auth_google_redirect_uri(),
        'grant_type'    => 'authorization_code',
    ]);
    $accessToken = is_array($tokens) ? (string) ($tokens['access_token'] ?? '') : '';
    if ($accessToken === '') {
        error_log('[arrivo-api] Google token exchange fallito');
        redirect_to('/auth/error?error=OAuthCallbackError');
    }

    $info = auth_http_json('GET', 'https://openidconnect.googleapis.com/v1/userinfo', null, $accessToken);
    $sub = is_array($info) ? (string) ($info['sub'] ?? '') : '';
    $email = is_array($info) ? mb_strtolower(trim((string) ($info['email'] ?? '')), 'UTF-8') : '';
    $emailVerified = is_array($info) && !empty($info['email_verified']);
    if ($sub === '' || $email === '' || !$emailVerified) {
        redirect_to('/auth/error?error=OAuthCallbackError');
    }

    $given = trim((string) ($info['given_name'] ?? ''));
    $family = trim((string) ($info['family_name'] ?? ''));
    $fullName = trim((string) ($info['name'] ?? ''));
    $picture = str_cut(trim((string) ($info['picture'] ?? '')), 500);

    $account = db_row('SELECT `userId` FROM `accounts` WHERE `provider` = ? AND `providerAccountId` = ?', ['google', $sub]);
    $user = $account !== null ? user_by_id((string) $account['userId']) : null;
    if ($user === null) {
        $user = user_by_email($email);
    }

    $now = now_db();
    if ($user !== null) {
        if ((int) $user['suspended'] === 1) {
            log_login_event($user['id'], false, 'google');
            redirect_to('/auth/error?error=AccessDenied');
        }
        $firstName = $given !== '' ? $given : (string) ($user['firstName'] ?? '');
        $lastName = $family !== '' ? $family : (string) ($user['lastName'] ?? '');
        $update = [
            'firstName'         => $firstName !== '' ? str_cut($firstName, 100) : null,
            'lastName'          => $lastName !== '' ? str_cut($lastName, 100) : null,
            'name'              => ($firstName !== '' && $lastName !== '') ? str_cut($firstName . ' ' . $lastName, 200) : ($user['name'] ?? null),
            'profileIncomplete' => ($firstName === '' || $lastName === ''),
            'updatedAt'         => $now,
        ];
        if (empty($user['emailVerified'])) {
            $update['emailVerified'] = $now;
        }
        if (empty($user['image']) && $picture !== '') {
            $update['image'] = $picture;
        }
        db_update('users', $user['id'], $update);
    } else {
        if ($given === '' && $family === '' && $fullName !== '') {
            $bits = preg_split('/\s+/', $fullName) ?: [];
            $given = (string) array_shift($bits);
            $family = implode(' ', $bits);
        }
        db_insert('users', [
            'id'                => new_id(),
            'name'              => $fullName !== '' ? str_cut($fullName, 200) : null,
            'firstName'         => $given !== '' ? str_cut($given, 100) : null,
            'lastName'          => $family !== '' ? str_cut($family, 100) : null,
            'email'             => $email,
            'emailVerified'     => $now,
            'image'             => $picture !== '' ? $picture : null,
            'password'          => null,
            'role'              => auth_initial_role($email),
            'profileIncomplete' => ($given === '' || $family === ''),
            'createdAt'         => $now,
            'updatedAt'         => $now,
        ]);
    }

    $user = user_by_email($email);
    if ($user === null) {
        redirect_to('/auth/error?error=OAuthCallbackError');
    }
    if ($account === null) {
        db_exec(
            'INSERT IGNORE INTO `accounts` (`id`, `userId`, `provider`, `providerAccountId`, `createdAt`) VALUES (?, ?, ?, ?, ?)',
            [new_id(), $user['id'], 'google', $sub, $now]
        );
    }

    log_login_event($user['id'], true, 'google');
    $user = ensure_admin_role($user);
    login_user($user);

    if ((int) $user['profileIncomplete'] === 1 && $user['role'] !== 'super_admin') {
        redirect_to('/completa-profilo');
    }
    redirect_to($callbackUrl === '/' ? role_home($user['role']) : $callbackUrl);
});

// ─── Helper (prefisso auth_) ────────────────────────────────────────────────

function auth_google_enabled(): bool
{
    return trim((string) config('google.client_id', '')) !== '' && trim((string) config('google.client_secret', '')) !== '';
}

function auth_google_redirect_uri(): string
{
    return app_url() . '/api/auth/callback/google';
}

function auth_initial_role(string $email): string
{
    $approved = db_val(
        "SELECT COUNT(*) FROM `locale_requests` WHERE `email` = ? AND `status` = 'approved'",
        [$email]
    );
    return (int) $approved > 0 ? 'gestore_locale' : 'cliente';
}

function auth_send_verification(string $email, string $firstName): void
{
    $token = random_token(32);
    db_exec('DELETE FROM `verification_tokens` WHERE `identifier` = ?', [$email]);
    db_insert('verification_tokens', [
        'token'      => $token,
        'identifier' => $email,
        'expires'    => now_db(24 * 3600),
    ]);
    send_verification_email($email, $token, $firstName);
}

function auth_b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function auth_b64url_decode(string $s): string
{
    $d = base64_decode(strtr($s, '-_', '+/'), true);
    return $d === false ? '' : $d;
}

/**
 * Richiesta HTTP verso Google. Restituisce il JSON decodificato o null.
 * @param array<string,string>|null $form
 */
function auth_http_json(string $method, string $url, ?array $form = null, ?string $bearer = null): ?array
{
    $headers = ['Accept: application/json'];
    if ($bearer !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer;
    }
    $payload = $form !== null ? http_build_query($form) : null;
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $payload);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'content'       => (string) $payload,
            'timeout'       => 15,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
    }

    if (!is_string($raw) || $code < 200 || $code >= 300) {
        error_log('[arrivo-api] Google HTTP ' . $code . ' su ' . $url);
        return null;
    }
    $json = json_decode($raw, true);
    return is_array($json) ? $json : null;
}
