<?php
declare(strict_types=1);

/**
 * Conversione righe DB → JSON per il frontend.
 * Stessi nomi campo del vecchio schema Prisma; date in ISO 8601 (stringhe);
 * booleani veri; mai password o token.
 */

const DATE_FIELDS = [
    'createdAt', 'updatedAt', 'emailVerified', 'passwordResetExpires', 'expires', 'expiresAt', 'resetAt',
];
const BOOL_FIELDS = ['suspended', 'profileIncomplete', 'isTest', 'success'];
const INT_FIELDS = ['numericId', 'loginAttempts', 'tokenVersion'];

/** Normalizza i tipi di una riga generica. */
function fmt_row(?array $row): ?array
{
    if ($row === null) {
        return null;
    }
    foreach ($row as $k => $v) {
        if (in_array($k, DATE_FIELDS, true)) {
            $row[$k] = $v === null ? null : iso((string) $v);
        } elseif (in_array($k, BOOL_FIELDS, true)) {
            $row[$k] = (bool) (int) $v;
        } elseif (in_array($k, INT_FIELDS, true)) {
            $row[$k] = $v === null ? null : (int) $v;
        }
    }
    return $row;
}

/** Utente per l'area admin (tutti i campi tranne password e token). */
function fmt_user(?array $u): ?array
{
    if ($u === null) {
        return null;
    }
    $hasPassword = isset($u['password']) && $u['password'] !== null && $u['password'] !== '';
    unset($u['password'], $u['passwordResetToken']);
    $u = fmt_row($u);
    $u['hasPassword'] = $hasPassword;
    return $u;
}

/** Utente della sessione, per /api/me e per il client. */
function fmt_session_user(?array $u): ?array
{
    if ($u === null) {
        return null;
    }
    return [
        'id'                => $u['id'],
        'email'             => $u['email'],
        'name'              => $u['name'] ?? (trim(($u['firstName'] ?? '') . ' ' . ($u['lastName'] ?? '')) ?: null),
        'image'             => $u['image'] ?? null,
        'role'              => $u['role'],
        'firstName'         => (string) ($u['firstName'] ?? ''),
        'lastName'          => (string) ($u['lastName'] ?? ''),
        'hasPassword'       => !empty($u['password']),
        'profileIncomplete' => (bool) (int) ($u['profileIncomplete'] ?? 0),
    ];
}

/** Lista di righe con fmt_row. */
function fmt_rows(array $rows): array
{
    return array_map('fmt_row', $rows);
}
