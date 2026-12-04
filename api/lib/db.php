<?php
declare(strict_types=1);

/**
 * Accesso MySQL via PDO + migrazioni automatiche dello schema.
 * Tutte le date sono salvate in UTC (DATETIME(3)).
 * I nomi delle colonne sono in camelCase come nel vecchio schema Prisma,
 * così il JSON restituito al frontend mantiene gli stessi campi.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $host = (string) config('db.host', 'localhost');
    $port = (int) config('db.port', 3306);
    $name = (string) config('db.name', '');
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, (string) config('db.user', ''), (string) config('db.pass', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    } catch (PDOException $e) {
        error_log('[arrivo-api] connessione DB fallita: ' . $e->getMessage());
        $GLOBALS['__db_error'] = 'connect:' . db_error_code($e);
        throw new HttpError('Database non raggiungibile. Riprova tra poco.', 503);
    }
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    db_migrate($pdo);
    return $pdo;
}

/** Codice MySQL di un errore PDO (es. 1045 = accesso negato), senza il messaggio. */
function db_error_code(Throwable $e): string
{
    if ($e instanceof PDOException && is_array($e->errorInfo) && isset($e->errorInfo[1])) {
        return (string) $e->errorInfo[1];
    }
    return (string) $e->getCode();
}

/** Esegue una query preparata e restituisce lo statement. */
function db_q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    foreach ($params as $k => $v) {
        $key = is_int($k) ? $k + 1 : (str_starts((string) $k, ':') ? (string) $k : ':' . $k);
        if (is_bool($v)) {
            $st->bindValue($key, $v ? 1 : 0, PDO::PARAM_INT);
        } elseif (is_int($v)) {
            $st->bindValue($key, $v, PDO::PARAM_INT);
        } elseif ($v === null) {
            $st->bindValue($key, null, PDO::PARAM_NULL);
        } else {
            $st->bindValue($key, (string) $v, PDO::PARAM_STR);
        }
    }
    $st->execute();
    return $st;
}

/** Prima riga o null. */
function db_row(string $sql, array $params = []): ?array
{
    $r = db_q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

/** Tutte le righe. */
function db_rows(string $sql, array $params = []): array
{
    return db_q($sql, $params)->fetchAll();
}

/**
 * Primo valore della prima riga o null.
 * @return mixed
 */
function db_val(string $sql, array $params = [])
{
    $v = db_q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/** Esegue e restituisce le righe modificate. */
function db_exec(string $sql, array $params = []): int
{
    return db_q($sql, $params)->rowCount();
}

/**
 * INSERT da array associativo.
 * @param array<string, mixed> $data
 */
function db_insert(string $table, array $data): void
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (:' . implode(', :', $cols) . ')';
    db_q($sql, $data);
}

/**
 * UPDATE da array associativo, WHERE id = :__id.
 * @param array<string, mixed> $data
 */
function db_update(string $table, string $id, array $data): int
{
    if (!$data) {
        return 0;
    }
    $sets = [];
    foreach (array_keys($data) as $c) {
        $sets[] = '`' . $c . '` = :' . $c;
    }
    $data['__id'] = $id;
    return db_exec('UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE `id` = :__id', $data);
}

/**
 * Transazione: esegue $fn dentro BEGIN/COMMIT, ROLLBACK su eccezione.
 * @return mixed
 */
function db_tx(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Placeholder "?, ?, ?" per IN (...). */
function db_in(array $values): string
{
    return implode(', ', array_fill(0, max(1, count($values)), '?'));
}

// ─── Migrazioni ─────────────────────────────────────────────────────────────

function db_migrate(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS `schema_version` (`v` INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $current = $pdo->query('SELECT MAX(`v`) FROM `schema_version`')->fetchColumn();
    $current = $current === null || $current === false ? 0 : (int) $current;

    $migrations = db_migrations();
    $target = count($migrations);
    if ($current >= $target) {
        return;
    }
    // Lock per evitare migrazioni concorrenti
    $got = $pdo->query("SELECT GET_LOCK('arrivo_migrate', 10)")->fetchColumn();
    try {
        $current = $pdo->query('SELECT MAX(`v`) FROM `schema_version`')->fetchColumn();
        $current = $current === null || $current === false ? 0 : (int) $current;
        for ($v = $current + 1; $v <= $target; $v++) {
            foreach ($migrations[$v - 1] as $sql) {
                $pdo->exec($sql);
            }
            $st = $pdo->prepare('INSERT INTO `schema_version` (`v`) VALUES (?)');
            $st->execute([$v]);
        }
    } finally {
        if ($got) {
            $pdo->query("SELECT RELEASE_LOCK('arrivo_migrate')");
        }
    }
}

/** @return array<int, array<int, string>> */
function db_migrations(): array
{
    $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        // ── v1: schema iniziale ─────────────────────────────────────────────
        [
            "CREATE TABLE IF NOT EXISTS `users` (
                `id` VARCHAR(30) NOT NULL,
                `numericId` INT NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(200) NULL,
                `firstName` VARCHAR(100) NULL,
                `lastName` VARCHAR(100) NULL,
                `email` VARCHAR(191) NOT NULL,
                `emailVerified` DATETIME(3) NULL,
                `image` VARCHAR(500) NULL,
                `password` VARCHAR(255) NULL,
                `phone` VARCHAR(50) NULL,
                `role` ENUM('super_admin','gestore_locale','manager','staff','cliente') NOT NULL DEFAULT 'cliente',
                `suspended` TINYINT(1) NOT NULL DEFAULT 0,
                `loginAttempts` INT NOT NULL DEFAULT 0,
                `passwordResetToken` VARCHAR(100) NULL,
                `passwordResetExpires` DATETIME(3) NULL,
                `profileIncomplete` TINYINT(1) NOT NULL DEFAULT 0,
                `isTest` TINYINT(1) NOT NULL DEFAULT 0,
                `tokenVersion` INT NOT NULL DEFAULT 0,
                `createdAt` DATETIME(3) NOT NULL,
                `updatedAt` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `users_numericId` (`numericId`),
                UNIQUE KEY `users_email` (`email`),
                UNIQUE KEY `users_reset_token` (`passwordResetToken`),
                KEY `users_created` (`createdAt`),
                KEY `users_role` (`role`),
                KEY `users_suspended` (`suspended`)
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `accounts` (
                `id` VARCHAR(30) NOT NULL,
                `userId` VARCHAR(30) NOT NULL,
                `provider` VARCHAR(50) NOT NULL,
                `providerAccountId` VARCHAR(191) NOT NULL,
                `createdAt` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `accounts_provider` (`provider`, `providerAccountId`),
                KEY `accounts_user` (`userId`),
                CONSTRAINT `accounts_user_fk` FOREIGN KEY (`userId`) REFERENCES `users` (`id`) ON DELETE CASCADE
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `sessions` (
                `id` CHAR(64) NOT NULL,
                `userId` VARCHAR(30) NOT NULL,
                `tokenVersion` INT NOT NULL DEFAULT 0,
                `createdAt` DATETIME(3) NOT NULL,
                `expiresAt` DATETIME(3) NOT NULL,
                `ipAddress` VARCHAR(64) NULL,
                PRIMARY KEY (`id`),
                KEY `sessions_user` (`userId`),
                KEY `sessions_expires` (`expiresAt`),
                CONSTRAINT `sessions_user_fk` FOREIGN KEY (`userId`) REFERENCES `users` (`id`) ON DELETE CASCADE
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `verification_tokens` (
                `token` VARCHAR(100) NOT NULL,
                `identifier` VARCHAR(191) NOT NULL,
                `expires` DATETIME(3) NOT NULL,
                PRIMARY KEY (`token`),
                KEY `vt_identifier` (`identifier`)
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `admin_logs` (
                `id` VARCHAR(30) NOT NULL,
                `createdAt` DATETIME(3) NOT NULL,
                `adminId` VARCHAR(30) NULL,
                `adminEmail` VARCHAR(191) NOT NULL,
                `targetId` VARCHAR(30) NULL,
                `targetEmail` VARCHAR(191) NOT NULL,
                `action` VARCHAR(100) NOT NULL,
                `details` TEXT NULL,
                PRIMARY KEY (`id`),
                KEY `admin_logs_created` (`createdAt`),
                KEY `admin_logs_target` (`targetId`),
                KEY `admin_logs_action` (`action`)
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `login_events` (
                `id` VARCHAR(30) NOT NULL,
                `userId` VARCHAR(30) NOT NULL,
                `createdAt` DATETIME(3) NOT NULL,
                `success` TINYINT(1) NOT NULL,
                `ipAddress` VARCHAR(64) NULL,
                `provider` VARCHAR(30) NOT NULL DEFAULT 'credentials',
                PRIMARY KEY (`id`),
                KEY `login_events_user` (`userId`, `createdAt`),
                KEY `login_events_success` (`success`, `createdAt`),
                KEY `login_events_created` (`createdAt`),
                CONSTRAINT `login_events_user_fk` FOREIGN KEY (`userId`) REFERENCES `users` (`id`) ON DELETE CASCADE
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `locale_requests` (
                `id` VARCHAR(30) NOT NULL,
                `nome` VARCHAR(200) NOT NULL,
                `tipo` VARCHAR(100) NULL,
                `citta` VARCHAR(100) NOT NULL,
                `email` VARCHAR(191) NOT NULL,
                `telefono` VARCHAR(50) NULL,
                `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                `note` TEXT NULL,
                `createdAt` DATETIME(3) NOT NULL,
                `updatedAt` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `locale_requests_status` (`status`, `createdAt`),
                KEY `locale_requests_email` (`email`)
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `restaurants` (
                `id` VARCHAR(30) NOT NULL,
                `name` VARCHAR(200) NOT NULL,
                `slug` VARCHAR(191) NOT NULL,
                `tipo` VARCHAR(100) NULL,
                `description` TEXT NULL,
                `address` VARCHAR(255) NULL,
                `city` VARCHAR(100) NULL,
                `zip` VARCHAR(20) NULL,
                `phone` VARCHAR(50) NULL,
                `email` VARCHAR(191) NULL,
                `hours` TEXT NULL,
                `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                `ownerId` VARCHAR(30) NULL,
                `createdAt` DATETIME(3) NOT NULL,
                `updatedAt` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `restaurants_slug` (`slug`),
                KEY `restaurants_status` (`status`, `createdAt`),
                KEY `restaurants_owner` (`ownerId`, `createdAt`),
                KEY `restaurants_city` (`city`),
                CONSTRAINT `restaurants_owner_fk` FOREIGN KEY (`ownerId`) REFERENCES `users` (`id`) ON DELETE SET NULL
            )" . $t,
            "CREATE TABLE IF NOT EXISTS `rate_limits` (
                `k` VARCHAR(191) NOT NULL,
                `cnt` INT NOT NULL DEFAULT 0,
                `resetAt` DATETIME(3) NOT NULL,
                PRIMARY KEY (`k`)
            )" . $t,
        ],
    ];
}
