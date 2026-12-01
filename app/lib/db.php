<?php

declare(strict_types=1);

// ====================================================================
// DB（詳細設計書 DB 編 §1）
// ====================================================================

function db(): PDO
{
    // つなぎは 1 つを使い回す。DB のファイルを入れ替えるとき（K-084）は db_close() で閉じてから入れ替える
    $pdo = $GLOBALS['RK_DB_PDO'] ?? null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $path = cfg('db_path');
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    try {
        $pdo = new PDO('sqlite:' . $path);
    } catch (PDOException $e) {
        app_log('DB connect failed: ' . $e->getMessage());
        // コマンドから動かしているとき（テストデータの作成など）は、理由を出して止める。
        // （画面のエラーの表示は、ここで DB につなぎ直そうとして同じ失敗をくり返し、メモリーを使い切るため使わない）
        if (PHP_SAPI === 'cli') {
            $isSqliteMissing = !extension_loaded('pdo_sqlite');
            fwrite(STDERR, ($isSqliteMissing ? 'PHP の SQLite の拡張（pdo_sqlite）が読み込まれていません。' : 'DB を開けません: ' . $path) . "\n" . $e->getMessage() . "\n");
            exit(1);
        }
        error_page(503);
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

/** DB のつなぎを閉じる（最後のつなぎが閉じると、SQLite は -wal を本体へ書き戻す。K-084 の入れ替えの前に使う） */
function db_close(): void
{
    $GLOBALS['RK_DB_PDO'] = null;
    gc_collect_cycles();
}

/** 1 つのトランザクションで実行する */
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
