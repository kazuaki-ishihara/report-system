<?php

declare(strict_types=1);

function db(): PDO
{
    $pdo = $GLOBALS['RK_DB_PDO'] ?? null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $path = cfg('db_path');
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, PRIVATE_DIRECTORY_MODE, true);
    }
    try {
        $pdo = new PDO('sqlite:' . $path);
    } catch (PDOException $e) {
        app_log('FEHLER Verbindung zur Datenbank fehlgeschlagen: ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            $isSqliteMissing = !extension_loaded('pdo_sqlite');
            fwrite(STDERR, ($isSqliteMissing ? msg('cli.sqlite_missing') : msg('cli.db_open_failed', ['path' => $path])) . "\n" . $e->getMessage() . "\n");
            exit(1);
        }
        error_page(HTTP_SERVICE_UNAVAILABLE);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $GLOBALS['RK_DB_PDO'] = $pdo;
    return $pdo;
}

function tx(callable $fn)
{
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $fn($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function db_val(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}
