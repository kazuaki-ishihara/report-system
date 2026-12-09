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
        $pdo = new PDO(SQLITE_DSN_PREFIX . $path);
    } catch (PDOException $exception) {
        app_log('FEHLER Verbindung zur Datenbank fehlgeschlagen: ' . $exception->getMessage());
        if (PHP_SAPI === SAPI_CLI) {
            $isSqliteMissing = !extension_loaded('pdo_sqlite');
            fwrite(STDERR, ($isSqliteMissing ? msg('cli.sqlite_missing') : msg('cli.db_open_failed', ['path' => $path])) . "\n" . $exception->getMessage() . "\n");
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

function tx(callable $work)
{
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $work($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $exception) {
        $pdo->exec('ROLLBACK');
        throw $exception;
    }
}

function db_one(string $sql, array $params = []): ?array
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}

function db_val(string $sql, array $params = [])
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    $value = $statement->fetchColumn();
    return $value === false ? null : $value;
}

function db_exec(string $sql, array $params = []): int
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement->rowCount();
}
