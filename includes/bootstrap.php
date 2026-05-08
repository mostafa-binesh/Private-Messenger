<?php
declare(strict_types=1);
// ============================================================
//  LIVEDESK v4 — Single-file PHP private messenger
// ============================================================
define('APP_ROOT',      dirname(__DIR__));
define('DATA_DIR',      APP_ROOT . '/livedesk_data');
define('USERS_FILE',    DATA_DIR . '/users.json');
define('MSGS_DIR',      DATA_DIR . '/messages');
define('UPLOADS_DIR',   DATA_DIR . '/uploads');
define('SESSIONS_FILE', DATA_DIR . '/sessions.json');
define('RATE_FILE',     DATA_DIR . '/rate.json');
define('PINS_FILE',     DATA_DIR . '/pins.json');
define('ONLINE_FILE',   DATA_DIR . '/online.json');
define('SIGNALS_FILE',  DATA_DIR . '/signals.json');
define('COOKIE_SID',    'ld_sid');
define('COOKIE_TTL',    86400 * 30);
define('MAX_FILE_MB',   20);
define('MAX_MSGS',      500);
define('RATE_LIMIT',    3);
define('RATE_WINDOW',   600);
define('ONLINE_TTL',    15); // seconds until considered offline

foreach ([DATA_DIR, MSGS_DIR, UPLOADS_DIR] as $d)
    if (!is_dir($d)) mkdir($d, 0755, true);
foreach ([USERS_FILE, SESSIONS_FILE, RATE_FILE, PINS_FILE, ONLINE_FILE, SIGNALS_FILE] as $f)
    if (!file_exists($f)) file_put_contents($f, '{}');

// ── Helpers ────────────────────────────────────────────────────
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function jload(string $f): array { $c = @file_get_contents($f); return $c ? (json_decode($c, true) ?? []) : []; }
function jsave(string $f, array $d): void { file_put_contents($f, json_encode($d), LOCK_EX); }
function human_size(int $b): string {
    if ($b < 1024) return $b . ' B';
    if ($b < 1048576) return round($b / 1024, 1) . ' KB';
    return round($b / 1048576, 1) . ' MB';
}
function conv_key(string $a, string $b): string { $p = [$a,$b]; sort($p); return implode('__', $p); }
function saved_key(string $u): string { return 'saved__' . $u; }
function msgs_file(string $key): string { return MSGS_DIR . '/' . preg_replace('/[^a-z0-9_]/', '', $key) . '.json'; }
function load_msgs(string $key): array {
    $f = msgs_file($key);
    return file_exists($f) ? (json_decode(file_get_contents($f), true) ?? []) : [];
}
function save_msgs(string $key, array $msgs): void {
    if (count($msgs) > MAX_MSGS) $msgs = array_slice($msgs, -MAX_MSGS);
    jsave(msgs_file($key), $msgs);
}
function push_msg(string $key, array $msg): array {
    $msgs = load_msgs($key); $msgs[] = $msg; save_msgs($key, $msgs); return $msg;
}

// ── Auth ────────────────────────────────────────────────────────
function current_user(): ?array {
    $sid = $_COOKIE[COOKIE_SID] ?? ''; if (!$sid) return null;
    $sessions = jload(SESSIONS_FILE);
    if (!isset($sessions[$sid])) return null;
    $uname = $sessions[$sid]['username'] ?? '';
    $users = jload(USERS_FILE);
    return $users[$uname] ?? null;
}
function make_session(string $username): void {
    $sid = bin2hex(random_bytes(24));
    $sessions = jload(SESSIONS_FILE);
    foreach ($sessions as $k => $v) if ($v['username'] === $username) unset($sessions[$k]);
    $sessions[$sid] = ['username' => $username, 'ts' => time()];
    jsave(SESSIONS_FILE, $sessions);
    setcookie(COOKIE_SID, $sid, time() + COOKIE_TTL, '/', '', false, true);
}

// ── Rate limit ─────────────────────────────────────────────────
function check_rate(string $ip): bool {
    $data = jload(RATE_FILE); $now = time(); $key = 'ip_' . md5($ip);
    $rec = $data[$key] ?? ['count' => 0, 'window_start' => $now];
    if ($now - $rec['window_start'] > RATE_WINDOW) $rec = ['count' => 0, 'window_start' => $now];
    if ($rec['count'] >= RATE_LIMIT) return false;
    $rec['count']++; $data[$key] = $rec; jsave(RATE_FILE, $data); return true;
}
function rate_retry_after(string $ip): int {
    $data = jload(RATE_FILE); $now = time(); $key = 'ip_' . md5($ip);
    $rec = $data[$key] ?? null; if (!$rec) return 0;
    return max(0, RATE_WINDOW - ($now - $rec['window_start']));
}
function rate_remaining(string $ip): int {
    $data = jload(RATE_FILE); $now = time(); $key = 'ip_' . md5($ip);
    $rec = $data[$key] ?? null;
    if (!$rec || $now - $rec['window_start'] > RATE_WINDOW) return RATE_LIMIT;
    return max(0, RATE_LIMIT - $rec['count']);
}

// ── Online status ───────────────────────────────────────────────
function ping_online(string $username): void {
    $data = jload(ONLINE_FILE); $data[$username] = time(); jsave(ONLINE_FILE, $data);
}
function is_online(string $username): bool {
    $data = jload(ONLINE_FILE);
    return isset($data[$username]) && (time() - $data[$username]) <= ONLINE_TTL;
}

function json_out(array $d, int $code = 200): void {
    http_response_code($code); header('Content-Type: application/json');
    echo json_encode($d); exit;
}

function request_ip(): string {
    return $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0';
}

function request_action(): string {
    return (string)($_POST['action'] ?? $_GET['action'] ?? '');
}

function is_once_media_mime(string $mime): bool {
    return str_starts_with($mime, 'image/') || str_starts_with($mime, 'video/');
}

function can_use_once_upload(array $files): bool {
    if (empty($files['name']) || !is_array($files['name'])) {
        return false;
    }

    $indexes = [];
    foreach ($files['name'] as $index => $name) {
        if ($name !== '') {
            $indexes[] = $index;
        }
    }

    if (count($indexes) !== 1) {
        return false;
    }

    $index = $indexes[0];
    $mime = (string)($files['type'][$index] ?? '');

    return is_once_media_mime($mime);
}

function msg_preview(array $message): array {
    return [
        'id' => $message['id'] ?? '',
        'from' => $message['from'] ?? '',
        'text' => $message['text'] ?? '',
        'type' => $message['type'] ?? 'text',
        'origname' => $message['origname'] ?? '',
        'voice' => !empty($message['voice']),
    ];
}

