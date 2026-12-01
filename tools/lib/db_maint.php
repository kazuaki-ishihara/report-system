<?php

declare(strict_types=1);

// ====================================================================
// ライトプラン（SSH なし）での DB の保守: システム管理者の端末の道具（K-084。G-28 §10）
//   PHP 8.3〜8.5（openssl・pdo_sqlite が要る）。リポジトリの dev_ono_check8_3 を取り出したフォルダーで流す。
//   合言葉は、本人が端末で入れる（画面に出さない）。AI には見せない。
//
//   順番（システム運用のマニュアル §9.13）:
//     1. php tools/lib/db_maint.php keygen --out ~/rkm/自宅.rkmkey --label 自宅の Ubuntu
//        → 出た「rkm1:…」を、DB の保守の画面の「鍵を登録する」に貼る。画面に出た見比べる文字と、道具に出た文字が同じかを確かめる
//     2. （サーバー）管理のトップで「メンテナンス中にする」→ 写し（.rkx）が app/maintenance/ にできる → FTP で落とす
//     3. php tools/lib/db_maint.php open ~/rkm/X….rkx --key ~/rkm/自宅.rkmkey   → 同じ名前の .sqlite ができる
//     4. （作業）.sqlite を直す。開発担当の手順に従う
//     5. php tools/lib/db_maint.php check ~/rkm/X….sqlite
//     6. php tools/lib/db_maint.php seal ~/rkm/X….sqlite --from ~/rkm/X….rkx --key ~/rkm/自宅.rkmkey --note "直した中身"
//        → .rki ができる → FTP で app/maintenance/ に上げる → 画面の「確かめる」→「反映」→ メンテナンスを終える
//     7. php tools/lib/db_maint.php prune ~/rkm --yes   （写しと作業の .sqlite を新しい 3 つまでにする）
// ====================================================================

require __DIR__ . '/../../app/lib/db_maint_format.php';

const TOOL_KEEP_GENERATIONS = 3;

function tool_fail(string $messageText): never
{
    fwrite(STDERR, 'エラー: ' . $messageText . "\n");
    exit(1);
}

function tool_usage(): void
{
    echo <<<'TEXT'
使い方（ライトプランでの DB の保守。K-084）:
  php tools/lib/db_maint.php keygen --out <鍵のファイル.rkmkey> --label <端末の名前>
      鍵を作り、画面に貼る公開鍵（rkm1:…）と見比べる文字を出す。合言葉は 12 文字以上
  php tools/lib/db_maint.php pubkey --key <鍵のファイル>
      公開鍵と見比べる文字を、もう一度出す（合言葉は要らない）
  php tools/lib/db_maint.php open <写し.rkx> --key <鍵のファイル> [--out <作業の.sqlite>]
      写しを復号して、作業の DB（.sqlite）を作る
  php tools/lib/db_maint.php check <作業の.sqlite>
      壊れていないか・つながりの切れた行・表ごとの行の数を出す
  php tools/lib/db_maint.php seal <作業の.sqlite> --from <写し.rkx> --key <鍵のファイル> [--note <メモ>] [--out <取り込み.rki>]
      取り込みのファイル（.rki）を作る（サーバーあてに暗号化し、鍵で署名する）
  php tools/lib/db_maint.php prune <フォルダー> [--yes]
      写し（.rkx）と作業の DB（.sqlite）を、新しい 3 つまでにする（--yes が無ければ、消すものを出すだけ）
合言葉を忘れたら: 画面で鍵を取り消し、keygen で作り直して登録し直す。
TEXT;
    echo "\n";
}

/** 引数を読む（--名前 値 と、そのほかの値） */
function tool_arguments(array $argumentList): array
{
    $optionByName = [];
    $positionalList = [];
    for ($index = 0; $index < count($argumentList); $index++) {
        if (strpos($argumentList[$index], '--') === 0) {
            $optionName = substr($argumentList[$index], 2);
            if ($optionName === 'yes') {
                $optionByName['yes'] = true;
                continue;
            }
            $optionByName[$optionName] = $argumentList[$index + 1] ?? tool_fail('--' . $optionName . ' のあとに値がありません');
            $index++;
        } else {
            $positionalList[] = $argumentList[$index];
        }
    }
    return [$optionByName, $positionalList];
}

/** 合言葉を入れてもらう（Linux では画面に出さない）。検証のときだけ --passphrase-file で読む */
function tool_passphrase(array $optionByName, string $promptText): string
{
    if (isset($optionByName['passphrase-file'])) {
        return rtrim((string) file_get_contents($optionByName['passphrase-file']), "\r\n");
    }
    fwrite(STDERR, $promptText);
    $isHidden = PHP_OS_FAMILY !== 'Windows' && function_exists('shell_exec') && @shell_exec('stty -echo 2>/dev/null') !== null;
    $line = fgets(STDIN);
    if ($isHidden) {
        @shell_exec('stty echo 2>/dev/null');
        fwrite(STDERR, "\n");
    }
    return rtrim((string) $line, "\r\n");
}

function tool_read(string $path): string
{
    if (!is_file($path)) {
        tool_fail('ファイルがありません: ' . $path);
    }
    return (string) file_get_contents($path);
}

function tool_write_private(string $path, string $bytes): void
{
    if (is_file($path)) {
        tool_fail('同じ名前のファイルがあります（上書きしません）: ' . $path);
    }
    if (file_put_contents($path, $bytes, LOCK_EX) === false) {
        tool_fail('書けません: ' . $path);
    }
    @chmod($path, 0600);
}

/** 作業の DB の確かめ（壊れ・つながり・行の数・古い SQLite で読めるか） */
function tool_check_database(string $databasePath): bool
{
    $headerBytes = (string) file_get_contents($databasePath, false, null, 0, 100);
    if (strpos($headerBytes, "SQLite format 3\000") !== 0) {
        echo "NG  SQLite の DB ではありません\n";
        return false;
    }
    $schemaFormat = unpack('N', substr($headerBytes, 44, 4))[1];
    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $integrityText = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
    $foreignKeyProblemCount = count($pdo->query('PRAGMA foreign_key_check')->fetchAll());
    $isOk = $integrityText === 'ok' && $schemaFormat <= 4;
    echo ($integrityText === 'ok' ? 'OK' : 'NG') . '  壊れの確かめ: ' . $integrityText . "\n";
    echo ($schemaFormat <= 4 ? 'OK' : 'NG') . '  DB のファイルの形: ' . $schemaFormat . "（4 以下ならサーバーで読める）\n";
    echo ($foreignKeyProblemCount === 0 ? 'OK' : '注意') . '  つながりの切れた行: ' . $foreignKeyProblemCount . "\n";
    echo "表ごとの行の数:\n";
    foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
        echo '  ' . $tableName . ': ' . (int) $pdo->query('SELECT COUNT(*) FROM "' . str_replace('"', '""', (string) $tableName) . '"')->fetchColumn() . "\n";
    }
    return $isOk;
}

[$optionByName, $positionalList] = tool_arguments(array_slice($argv, 1));
$command = array_shift($positionalList) ?? '';
if (!function_exists('openssl_encrypt') || !extension_loaded('pdo_sqlite')) {
    tool_fail('PHP の openssl と pdo_sqlite が要ります（php -m で確かめてください）');
}

switch ($command) {
    case 'keygen':
        $outputPath = $optionByName['out'] ?? tool_fail('--out <鍵のファイル> を付けてください');
        $labelText = $optionByName['label'] ?? tool_fail('--label <端末の名前> を付けてください');
        $passphrase = tool_passphrase($optionByName, '合言葉（' . DB_MAINT_PASSPHRASE_MIN_LENGTH . ' 文字以上。画面には出ません）: ');
        if (!isset($optionByName['passphrase-file']) && tool_passphrase($optionByName, 'もう一度: ') !== $passphrase) {
            tool_fail('合言葉が一致しません');
        }
        try {
            $keyFileText = db_maint_build_key_file($passphrase, $labelText);
        } catch (RuntimeException $keyError) {
            tool_fail($keyError->getMessage());
        }
        tool_write_private($outputPath, $keyFileText);
        $keyFile = db_maint_read_key_file($keyFileText);
        echo "鍵を作りました: {$outputPath}\n（このファイルは端末から出さないでください。合言葉は紙などに控えず、忘れたら作り直します）\n\n";
        echo "画面の「鍵を登録する」に貼る公開鍵:\n" . db_maint_public_key_text($keyFile['enc_pub'], $keyFile['sign_pub']) . "\n\n";
        echo '見比べる文字: ' . db_maint_fingerprint($keyFile['key_id']) . "\n";
        break;

    case 'pubkey':
        $keyFile = db_maint_read_key_file(tool_read($optionByName['key'] ?? tool_fail('--key <鍵のファイル> を付けてください')));
        echo db_maint_public_key_text($keyFile['enc_pub'], $keyFile['sign_pub']) . "\n\n見比べる文字: " . db_maint_fingerprint($keyFile['key_id']) . "\n";
        break;

    case 'open':
        $exportPath = $positionalList[0] ?? tool_fail('写し（.rkx）を指定してください');
        $keyFile = db_maint_read_key_file(tool_read($optionByName['key'] ?? tool_fail('--key <鍵のファイル> を付けてください')));
        $outputPath = $optionByName['out'] ?? preg_replace('/\.rkx\z/', '', $exportPath) . '.sqlite';
        try {
            $secretKeys = db_maint_unlock_key_file($keyFile, tool_passphrase($optionByName, '合言葉: '));
            $databaseBytes = db_maint_open_export(tool_read($exportPath), $secretKeys['enc_private'], $keyFile['key_id']);
        } catch (RuntimeException $openError) {
            tool_fail($openError->getMessage());
        }
        tool_write_private($outputPath, $databaseBytes);
        echo "復号しました: {$outputPath}\n";
        tool_check_database($outputPath);
        break;

    case 'check':
        exit(tool_check_database($positionalList[0] ?? tool_fail('作業の DB（.sqlite）を指定してください')) ? 0 : 1);

    case 'seal':
        $databasePath = $positionalList[0] ?? tool_fail('作業の DB（.sqlite）を指定してください');
        $exportPath = $optionByName['from'] ?? tool_fail('--from <もとにした写し.rkx> を付けてください');
        $keyFile = db_maint_read_key_file(tool_read($optionByName['key'] ?? tool_fail('--key <鍵のファイル> を付けてください')));
        if (!tool_check_database($databasePath)) {
            tool_fail('作業の DB に問題があるので、取り込みのファイルを作りません');
        }
        $export = db_maint_read_export(tool_read($exportPath));
        // ひとまとまりの形にそろえる（-wal を本体に入れ、WAL でない形にする）
        $normalizedPath = $databasePath . '.seal_tmp';
        if (is_file($normalizedPath)) {
            unlink($normalizedPath);
        }
        $pdo = new PDO('sqlite:' . $databasePath);
        $pdo->exec('VACUUM INTO ' . $pdo->quote($normalizedPath));
        $pdo = null;
        $databaseBytes = (string) file_get_contents($normalizedPath);
        unlink($normalizedPath);
        $outputPath = $optionByName['out'] ?? dirname($databasePath) . DIRECTORY_SEPARATOR . $export['header']['export_code'] . '_' . date('Ymd-His') . '.rki';
        try {
            $secretKeys = db_maint_unlock_key_file($keyFile, tool_passphrase($optionByName, '合言葉: '));
            $importBytes = db_maint_build_import($databaseBytes, (string) $export['header']['export_code'], (string) $export['header']['server_pub'],
                $secretKeys['sign_private'], $keyFile['key_id'], (string) ($optionByName['note'] ?? ''), date('Y-m-d H:i:s'));
        } catch (RuntimeException $sealError) {
            tool_fail($sealError->getMessage());
        }
        tool_write_private($outputPath, $importBytes);
        echo "\n取り込みのファイルを作りました: {$outputPath}\nFTP で、サイトの app/maintenance/ に上げ、DB の保守の画面で「確かめる」を押してください。\n";
        break;

    case 'prune':
        $directory = $positionalList[0] ?? tool_fail('フォルダーを指定してください');
        foreach (['rkx', 'sqlite', 'rki'] as $extension) {
            $pathList = glob(rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . 'X*.' . $extension) ?: [];
            rsort($pathList);
            foreach (array_slice($pathList, TOOL_KEEP_GENERATIONS) as $oldPath) {
                if (!empty($optionByName['yes'])) {
                    unlink($oldPath);
                    echo "消しました: {$oldPath}\n";
                } else {
                    echo "消すもの: {$oldPath}\n";
                }
            }
        }
        if (empty($optionByName['yes'])) {
            echo "（--yes を付けると消します。新しい " . TOOL_KEEP_GENERATIONS . " つは残します）\n";
        }
        break;

    default:
        tool_usage();
        exit($command === '' || $command === 'help' || $command === '--help' ? 0 : 1);
}
