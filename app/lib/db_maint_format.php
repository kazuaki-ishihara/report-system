<?php

declare(strict_types=1);

// ====================================================================
// ライトプラン（SSH なし）での DB の保守（K-084）: 写しと取り込みのファイルの形
//   サーバー（app/lib/db_maint.php）と、システム管理者の端末の道具（tools/lib/db_maint.php）の両方が読む。
//   このファイルは、ほかの app のファイルに頼らない（道具が単独で読み込むため）。PHP 8.3〜8.5。openssl だけを使う
//   （サーバーに sodium があるかは確かめられていないため。openssl はこのシステムの暗号化で必ずある）。
//
//   鍵: 端末ごとに RSA-3072 の組を 2 つ（暗号化用・署名用）。サーバーも暗号化用の組を 1 つ持つ（app/keys/maint_server.pem）。
//   写し（.rkx。サーバー → 端末）:
//     "RKM-EXPORT-1\n" + base64(見出しの JSON) + "\n" + 暗号文
//     見出し: export_code・created_at・db_sha256・db_size・server_pub・iv・recipients[{key_id, wrapped}]
//   取り込み（.rki。端末 → サーバー）:
//     "RKM-IMPORT-1\n" + base64(見出しの JSON) + "\n" + base64(署名) + "\n" + 暗号文
//     見出し: base_export_code・created_at・db_sha256・db_size・signer_key_id・wrapped（サーバーの公開鍵で包む）・iv・note
//     署名: RSA-SHA256（見出しの行 + "\n" + 暗号文の SHA-256）
//   暗号文はどちらも tag（16 バイト）+ AES-256-GCM の本体。付加データは見出しの行
//   端末の鍵のファイル（.rkmkey）:
//     JSON {format, label, enc_pub, sign_pub, salt, iterations, iv, sealed_secret}。秘密の鍵 2 つ（PEM）を、合言葉から
//     PBKDF2-SHA256（60 万回）で作った鍵の AES-256-GCM で包む
// ====================================================================

const DB_MAINT_EXPORT_MAGIC = "RKM-EXPORT-1\n";
const DB_MAINT_IMPORT_MAGIC = "RKM-IMPORT-1\n";
const DB_MAINT_PUBLIC_KEY_PREFIX = 'rkm1:';
const DB_MAINT_PASSPHRASE_MIN_LENGTH = 12;
const DB_MAINT_PBKDF2_ITERATIONS = 600000;
const DB_MAINT_RSA_BITS = 3072;

/** openssl の設定ファイルの指定（Windows では設定ファイルが無いと鍵を作れないので、空のファイルを渡す） */
function db_maint_openssl_options(): array
{
    if (PHP_OS_FAMILY !== 'Windows' || getenv('OPENSSL_CONF') !== false) {
        return [];
    }
    $configPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rkm_openssl_empty.cnf';
    if (!is_file($configPath)) {
        file_put_contents($configPath, '');
    }
    return ['config' => $configPath];
}

/**
 * RSA の鍵の組を作る。
 *
 * @return array{private: string, public: string} どちらも PEM
 */
function db_maint_rsa_keypair(): array
{
    $options = db_maint_openssl_options();
    $privateKey = openssl_pkey_new(['private_key_bits' => DB_MAINT_RSA_BITS, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $options);
    if ($privateKey === false || !openssl_pkey_export($privateKey, $privatePem, null, $options)) {
        throw new RuntimeException('鍵を作れません（openssl）: ' . (string) openssl_error_string());
    }
    $details = openssl_pkey_get_details($privateKey);
    return ['private' => (string) $privatePem, 'public' => (string) $details['key']];
}

/** 鍵の番号（公開鍵 2 つの SHA-256 の頭 8 バイト。16 進） */
function db_maint_key_id(string $encryptPublicPem, string $signPublicPem): string
{
    return substr(hash('sha256', trim($encryptPublicPem) . "\n" . trim($signPublicPem)), 0, 16);
}

/** 見比べ用の短い文字（例 3F2A-9C01-77BE-0D4C。登録のときに端末と画面で見比べる） */
function db_maint_fingerprint(string $keyId): string
{
    return strtoupper(implode('-', str_split($keyId, 4)));
}

/** 公開鍵の文字（登録の画面に貼る 1 行） */
function db_maint_public_key_text(string $encryptPublicPem, string $signPublicPem): string
{
    return DB_MAINT_PUBLIC_KEY_PREFIX . base64_encode((string) json_encode(['enc' => $encryptPublicPem, 'sign' => $signPublicPem], JSON_UNESCAPED_SLASHES));
}

/**
 * 公開鍵の文字を読む。形が違えば null。
 *
 * @return array{enc_pub: string, sign_pub: string, key_id: string}|null
 */
function db_maint_parse_public_key(string $publicKeyText): ?array
{
    $publicKeyText = preg_replace('/\s+/', '', $publicKeyText) ?? '';
    if (strpos($publicKeyText, DB_MAINT_PUBLIC_KEY_PREFIX) !== 0) {
        return null;
    }
    $decoded = json_decode((string) base64_decode(substr($publicKeyText, strlen(DB_MAINT_PUBLIC_KEY_PREFIX)), true), true);
    if (!is_array($decoded) || !is_string($decoded['enc'] ?? null) || !is_string($decoded['sign'] ?? null)) {
        return null;
    }
    foreach ([$decoded['enc'], $decoded['sign']] as $publicPem) {
        $publicKey = openssl_pkey_get_public($publicPem);
        $details = $publicKey === false ? false : openssl_pkey_get_details($publicKey);
        if ($details === false || ($details['type'] ?? -1) !== OPENSSL_KEYTYPE_RSA || (int) $details['bits'] < DB_MAINT_RSA_BITS) {
            return null;
        }
    }
    return ['enc_pub' => $decoded['enc'], 'sign_pub' => $decoded['sign'], 'key_id' => db_maint_key_id($decoded['enc'], $decoded['sign'])];
}

/** AES-256-GCM で暗号化する。tag（16 バイト）+ 本体を返す */
function db_maint_aes_encrypt(string $plainBytes, string $fileKey, string $iv, string $additionalData): string
{
    $tag = '';
    $cipherBytes = openssl_encrypt($plainBytes, 'aes-256-gcm', $fileKey, OPENSSL_RAW_DATA, $iv, $tag, $additionalData, 16);
    if ($cipherBytes === false) {
        throw new RuntimeException('暗号化できません（openssl）');
    }
    return $tag . $cipherBytes;
}

/** AES-256-GCM で復号する。壊れていれば null */
function db_maint_aes_decrypt(string $taggedCipherBytes, string $fileKey, string $iv, string $additionalData): ?string
{
    if (strlen($taggedCipherBytes) < 16) {
        return null;
    }
    $plainBytes = openssl_decrypt(substr($taggedCipherBytes, 16), 'aes-256-gcm', $fileKey, OPENSSL_RAW_DATA, $iv, substr($taggedCipherBytes, 0, 16), $additionalData);
    return $plainBytes === false ? null : $plainBytes;
}

/** ファイルの鍵を、相手の公開鍵で包む（RSA-OAEP） */
function db_maint_wrap_key(string $fileKey, string $publicPem): string
{
    if (!openssl_public_encrypt($fileKey, $wrappedBytes, $publicPem, OPENSSL_PKCS1_OAEP_PADDING)) {
        throw new RuntimeException('鍵を包めません（openssl）');
    }
    return base64_encode($wrappedBytes);
}

/** 包んだファイルの鍵を、自分の秘密の鍵で開く。開けなければ null */
function db_maint_unwrap_key(string $wrappedText, string $privatePem): ?string
{
    $wrappedBytes = base64_decode($wrappedText, true);
    if ($wrappedBytes === false || !@openssl_private_decrypt($wrappedBytes, $fileKey, $privatePem, OPENSSL_PKCS1_OAEP_PADDING) || strlen((string) $fileKey) !== 32) {
        return null;
    }
    return (string) $fileKey;
}

/** 見出しの行を作る */
function db_maint_header_line(array $header): string
{
    return base64_encode((string) json_encode($header, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/**
 * 写しを作る（DB のファイルの中身を、登録した鍵ごとに読める形で暗号化する）。
 *
 * @param array<int, array{key_id: string, enc_pub: string}> $recipientList
 */
function db_maint_build_export(string $databaseBytes, string $exportCode, string $serverPublicPem, array $recipientList, string $createdAt): string
{
    $fileKey = random_bytes(32);
    $iv = random_bytes(12);
    $wrappedList = [];
    foreach ($recipientList as $recipient) {
        $wrappedList[] = ['key_id' => $recipient['key_id'], 'wrapped' => db_maint_wrap_key($fileKey, $recipient['enc_pub'])];
    }
    $headerLine = db_maint_header_line([
        'export_code' => $exportCode, 'created_at' => $createdAt, 'db_sha256' => hash('sha256', $databaseBytes), 'db_size' => strlen($databaseBytes),
        'server_pub' => $serverPublicPem, 'iv' => base64_encode($iv), 'recipients' => $wrappedList,
    ]);
    return DB_MAINT_EXPORT_MAGIC . $headerLine . "\n" . db_maint_aes_encrypt($databaseBytes, $fileKey, $iv, $headerLine);
}

/**
 * 写しの見出しだけを読む（復号しない）。
 *
 * @return array{header: array, header_line: string, cipher: string}
 */
function db_maint_read_export(string $exportBytes): array
{
    if (strpos($exportBytes, DB_MAINT_EXPORT_MAGIC) !== 0) {
        throw new RuntimeException('写しのファイルではありません（.rkx の形と違います）');
    }
    $restBytes = substr($exportBytes, strlen(DB_MAINT_EXPORT_MAGIC));
    $lineEnd = strpos($restBytes, "\n");
    if ($lineEnd === false) {
        throw new RuntimeException('写しのファイルが途中で切れています');
    }
    $headerLine = substr($restBytes, 0, $lineEnd);
    $header = json_decode((string) base64_decode($headerLine, true), true);
    if (!is_array($header) || !isset($header['export_code'], $header['iv'], $header['recipients'], $header['server_pub'], $header['db_sha256'])) {
        throw new RuntimeException('写しの見出しが読めません');
    }
    return ['header' => $header, 'header_line' => $headerLine, 'cipher' => substr($restBytes, $lineEnd + 1)];
}

/** 写しを、端末の秘密の鍵で復号する。DB のファイルの中身を返す */
function db_maint_open_export(string $exportBytes, string $encryptPrivatePem, string $keyId): string
{
    $export = db_maint_read_export($exportBytes);
    $fileKey = null;
    foreach ($export['header']['recipients'] as $recipient) {
        if (($recipient['key_id'] ?? '') === $keyId) {
            $fileKey = db_maint_unwrap_key((string) $recipient['wrapped'], $encryptPrivatePem);
        }
    }
    if ($fileKey === null) {
        throw new RuntimeException('この写しは、この鍵では開けません（写しを作ったときに登録されていなかった鍵か、取り消した鍵です）');
    }
    $databaseBytes = db_maint_aes_decrypt($export['cipher'], $fileKey, (string) base64_decode((string) $export['header']['iv'], true), $export['header_line']);
    if ($databaseBytes === null || !hash_equals((string) $export['header']['db_sha256'], hash('sha256', $databaseBytes))) {
        throw new RuntimeException('写しが壊れているか、書き換えられています（復号できません）');
    }
    return $databaseBytes;
}

/** 取り込みのファイルを作る（サーバーの公開鍵で暗号化し、端末の鍵で署名する） */
function db_maint_build_import(string $databaseBytes, string $baseExportCode, string $serverPublicPem, string $signPrivatePem, string $signerKeyId, string $noteText, string $createdAt): string
{
    $fileKey = random_bytes(32);
    $iv = random_bytes(12);
    $headerLine = db_maint_header_line([
        'base_export_code' => $baseExportCode, 'created_at' => $createdAt, 'db_sha256' => hash('sha256', $databaseBytes), 'db_size' => strlen($databaseBytes),
        'signer_key_id' => $signerKeyId, 'wrapped' => db_maint_wrap_key($fileKey, $serverPublicPem), 'iv' => base64_encode($iv),
        'note' => substr($noteText, 0, 600),
    ]);
    $cipherBytes = db_maint_aes_encrypt($databaseBytes, $fileKey, $iv, $headerLine);
    if (!openssl_sign($headerLine . "\n" . hash('sha256', $cipherBytes, true), $signature, $signPrivatePem, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('署名できません（openssl）');
    }
    return DB_MAINT_IMPORT_MAGIC . $headerLine . "\n" . base64_encode($signature) . "\n" . $cipherBytes;
}

/**
 * 取り込みのファイルの見出しと署名を読む（復号しない）。
 *
 * @return array{header: array, header_line: string, signature: string, cipher: string}
 */
function db_maint_read_import(string $importBytes): array
{
    if (strpos($importBytes, DB_MAINT_IMPORT_MAGIC) !== 0) {
        throw new RuntimeException('取り込みのファイルではありません（.rki の形と違います）');
    }
    $restBytes = substr($importBytes, strlen(DB_MAINT_IMPORT_MAGIC));
    $firstEnd = strpos($restBytes, "\n");
    $secondEnd = $firstEnd === false ? false : strpos($restBytes, "\n", $firstEnd + 1);
    if ($firstEnd === false || $secondEnd === false) {
        throw new RuntimeException('取り込みのファイルが途中で切れています');
    }
    $headerLine = substr($restBytes, 0, $firstEnd);
    $header = json_decode((string) base64_decode($headerLine, true), true);
    $signature = base64_decode(substr($restBytes, $firstEnd + 1, $secondEnd - $firstEnd - 1), true);
    if (!is_array($header) || !isset($header['base_export_code'], $header['signer_key_id'], $header['wrapped'], $header['iv'], $header['db_sha256']) || $signature === false) {
        throw new RuntimeException('取り込みのファイルの見出しが読めません');
    }
    return ['header' => $header, 'header_line' => $headerLine, 'signature' => $signature, 'cipher' => substr($restBytes, $secondEnd + 1)];
}

/** 取り込みのファイルの署名を確かめる */
function db_maint_verify_import(array $import, string $signPublicPem): bool
{
    return openssl_verify($import['header_line'] . "\n" . hash('sha256', $import['cipher'], true), $import['signature'], $signPublicPem, OPENSSL_ALGO_SHA256) === 1;
}

/** 取り込みのファイルを、サーバーの秘密の鍵で復号する。DB のファイルの中身を返す */
function db_maint_open_import(array $import, string $serverPrivatePem): string
{
    $fileKey = db_maint_unwrap_key((string) $import['header']['wrapped'], $serverPrivatePem);
    if ($fileKey === null) {
        throw new RuntimeException('このサーバーあてのファイルではありません（別のサーバーの写しから作ったものです）');
    }
    $databaseBytes = db_maint_aes_decrypt($import['cipher'], $fileKey, (string) base64_decode((string) $import['header']['iv'], true), $import['header_line']);
    if ($databaseBytes === null || !hash_equals((string) $import['header']['db_sha256'], hash('sha256', $databaseBytes))) {
        throw new RuntimeException('取り込みのファイルが壊れているか、書き換えられています');
    }
    return $databaseBytes;
}

/** 合言葉から、鍵のファイルを包む鍵を作る */
function db_maint_passphrase_key(string $passphrase, string $salt, int $iterations): string
{
    return hash_pbkdf2('sha256', $passphrase, $salt, $iterations, 32, true);
}

/** 端末の鍵のファイルを作る（秘密の鍵 2 つを合言葉で包む）。中身（JSON）を返す */
function db_maint_build_key_file(string $passphrase, string $labelText): string
{
    if (strlen($passphrase) < DB_MAINT_PASSPHRASE_MIN_LENGTH) {
        throw new RuntimeException('合言葉は ' . DB_MAINT_PASSPHRASE_MIN_LENGTH . ' 文字以上にしてください');
    }
    $encryptPair = db_maint_rsa_keypair();
    $signPair = db_maint_rsa_keypair();
    $salt = random_bytes(16);
    $iv = random_bytes(12);
    $secretJson = (string) json_encode(['enc' => $encryptPair['private'], 'sign' => $signPair['private']]);
    $keyFile = [
        'format' => 'rkmkey1', 'label' => $labelText, 'enc_pub' => $encryptPair['public'], 'sign_pub' => $signPair['public'],
        'salt' => base64_encode($salt), 'iterations' => DB_MAINT_PBKDF2_ITERATIONS, 'iv' => base64_encode($iv),
        'sealed_secret' => base64_encode(db_maint_aes_encrypt($secretJson, db_maint_passphrase_key($passphrase, $salt, DB_MAINT_PBKDF2_ITERATIONS), $iv, 'rkmkey1')),
    ];
    return (string) json_encode($keyFile, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
}

/**
 * 端末の鍵のファイルの公開鍵だけを読む（合言葉は要らない）。
 *
 * @return array{enc_pub: string, sign_pub: string, key_id: string, label: string, data: array}
 */
function db_maint_read_key_file(string $keyFileText): array
{
    $keyData = json_decode($keyFileText, true);
    if (!is_array($keyData) || ($keyData['format'] ?? '') !== 'rkmkey1' || !is_string($keyData['enc_pub'] ?? null) || !is_string($keyData['sign_pub'] ?? null)) {
        throw new RuntimeException('鍵のファイルではありません');
    }
    return ['enc_pub' => $keyData['enc_pub'], 'sign_pub' => $keyData['sign_pub'], 'key_id' => db_maint_key_id($keyData['enc_pub'], $keyData['sign_pub']),
            'label' => (string) ($keyData['label'] ?? ''), 'data' => $keyData];
}

/**
 * 端末の鍵のファイルを合言葉で開く。
 *
 * @return array{enc_private: string, sign_private: string}
 */
function db_maint_unlock_key_file(array $keyFile, string $passphrase): array
{
    $keyData = $keyFile['data'];
    $secretJson = db_maint_aes_decrypt((string) base64_decode((string) $keyData['sealed_secret'], true),
        db_maint_passphrase_key($passphrase, (string) base64_decode((string) $keyData['salt'], true), (int) $keyData['iterations']),
        (string) base64_decode((string) $keyData['iv'], true), 'rkmkey1');
    $secret = $secretJson === null ? null : json_decode($secretJson, true);
    if (!is_array($secret) || !is_string($secret['enc'] ?? null) || !is_string($secret['sign'] ?? null)) {
        throw new RuntimeException('合言葉が違います');
    }
    return ['enc_private' => $secret['enc'], 'sign_private' => $secret['sign']];
}
