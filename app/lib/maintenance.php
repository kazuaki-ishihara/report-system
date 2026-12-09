<?php

declare(strict_types=1);

const MAINTENANCE_MESSAGE_MAX_LENGTH = 100;

const MAINTENANCE_GRACE_SECONDS = 120;

function maintenance_grace_seconds(): int
{
    if (cfg('verify_mode') === true) {
        $headerText = (string) ($_SERVER['HTTP_X_VERIFY_GRACE'] ?? '');
        return preg_match('/\A\d{1,4}\z/', $headerText) === 1 ? (int) $headerText : 0;
    }
    return MAINTENANCE_GRACE_SECONDS;
}

function maintenance_stored_state(): ?array
{
    $storedValue = db_val("SELECT value FROM app_state WHERE name = 'maintenance'");
    $state = $storedValue === null ? null : json_decode((string) $storedValue, true);
    if (!is_array($state) || !isset($state['until']) || (string) $state['until'] <= now()) {
        return null;
    }
    return $state;
}

function maintenance_pending_state(): ?array
{
    $state = maintenance_stored_state();
    if ($state === null || (string) ($state['starts_at'] ?? '') === '' || (string) $state['starts_at'] <= now()) {
        return null;
    }
    return ['until' => (string) $state['until'], 'message' => (string) ($state['message'] ?? ''), 'starts_at' => (string) $state['starts_at']];
}

function maintenance_pending_notice_text(): string
{
    $pendingState = maintenance_pending_state();
    if ($pendingState === null) {
        return '';
    }
    return msg('{starts} からメンテナンスのため、保存などの操作ができなくなります（{until} まで）。書いている報告は、自動で下書きに保存します。',
        ['starts' => display_datetime($pendingState['starts_at']), 'until' => display_datetime($pendingState['until'])]);
}

function maintenance_state(): ?array
{
    static $cachedState = false;
    if ($cachedState !== false) {
        return $cachedState;
    }
    $state = maintenance_stored_state();
    if ($state === null || ((string) ($state['starts_at'] ?? '') !== '' && (string) $state['starts_at'] > now())) {
        $cachedState = null;
        return null;
    }
    $cachedState = [
        'until'      => (string) $state['until'],
        'message'    => (string) ($state['message'] ?? ''),
        'started_by' => (int) ($state['started_by'] ?? 0),
        'started_at' => (string) ($state['started_at'] ?? ''),
    ];
    return $cachedState;
}

function maintenance_blocks(?array $user): bool
{
    return maintenance_state() !== null && ($user === null || !can_manage_system($user));
}

function maintenance_notice_text(): string
{
    $state = maintenance_state();
    if ($state === null) {
        return '';
    }
    $noticeText = msg('メンテナンス中です（{until} まで）。この間は保存などの操作ができません。入力中の内容は、終わってから保存してください。',
        ['until' => display_datetime($state['until'])]);
    return $state['message'] !== '' ? $noticeText . "\n" . $state['message'] : $noticeText;
}

function maintenance_login_text(): string
{
    $state = maintenance_state();
    if ($state === null) {
        return '';
    }
    $noticeText = msg('メンテナンス中です（{until} まで）。この間は、課長のほかはログインできません。終わってからログインしてください。',
        ['until' => display_datetime($state['until'])]);
    return $state['message'] !== '' ? $noticeText . "\n" . $state['message'] : $noticeText;
}

function maintenance_start(string $untilText, string $messageText, int $userId, int $graceSeconds = 0): void
{
    db_exec(
        "INSERT INTO app_state (name, value) VALUES ('maintenance', ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value",
        [json_encode(['until' => $untilText, 'message' => $messageText, 'started_by' => $userId, 'started_at' => now(),
                      'starts_at' => date('Y-m-d H:i:s', time() + max(0, $graceSeconds))], JSON_UNESCAPED_UNICODE)]
    );
}

function maintenance_end(): void
{
    db_exec("DELETE FROM app_state WHERE name = 'maintenance'");
}
