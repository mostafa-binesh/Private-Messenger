<?php
declare(strict_types=1);

function handle_request(string $action, ?array $me, string $ip): void {
    if (isset($_GET['dl'])) {
        serve_download(current_user());
    }

    if ($action === '') {
        return;
    }

    if ($action === 'register') {
        $uname = strtolower(trim($_POST['username'] ?? ''));
        $pass  = $_POST['password'] ?? '';
        $disp  = trim($_POST['display'] ?? $uname);
        if (!preg_match('/^[a-z0-9_]{3,30}$/', $uname)) {
            json_out(['ok' => false, 'error' => 'Username: 3-30 chars, a-z 0-9 _ only.']);
        }
        if (strlen($pass) < 6) {
            json_out(['ok' => false, 'error' => 'Password must be at least 6 characters.']);
        }
        $users = jload(USERS_FILE);
        if (isset($users[$uname])) {
            json_out(['ok' => false, 'error' => 'Username already taken.']);
        }
        $users[$uname] = [
            'username' => $uname,
            'display' => $disp ?: $uname,
            'password' => password_hash($pass, PASSWORD_DEFAULT),
            'created' => time(),
            'bio' => '',
            'photo' => '',
        ];
        jsave(USERS_FILE, $users);
        make_session($uname);
        json_out(['ok' => true, 'username' => $uname, 'display' => $disp ?: $uname, 'photo' => '']);
    }

    if ($action === 'login') {
        if (!check_rate($ip)) {
            json_out([
                'ok' => false,
                'error' => 'Too many attempts. Retry in ' . rate_retry_after($ip) . 's.',
                'rate_limited' => true,
            ], 429);
        }
        $uname = strtolower(trim($_POST['username'] ?? ''));
        $pass = $_POST['password'] ?? '';
        $users = jload(USERS_FILE);
        if (!isset($users[$uname]) || !password_verify($pass, $users[$uname]['password'])) {
            json_out([
                'ok' => false,
                'error' => 'Invalid username or password.',
                'remaining' => rate_remaining($ip),
            ]);
        }
        make_session($uname);
        json_out([
            'ok' => true,
            'username' => $uname,
            'display' => $users[$uname]['display'],
            'photo' => $users[$uname]['photo'] ?? '',
        ]);
    }

    if ($action === 'logout') {
        $sid = $_COOKIE[COOKIE_SID] ?? '';
        if ($sid) {
            $sessions = jload(SESSIONS_FILE);
            unset($sessions[$sid]);
            jsave(SESSIONS_FILE, $sessions);
            setcookie(COOKIE_SID, '', time() - 3600, '/');
        }
        json_out(['ok' => true]);
    }

    $authReq = [
        'send',
        'messages',
        'contacts',
        'search',
        'react',
        'file_upload',
        'update_profile',
        'upload_photo',
        'pin',
        'unpin',
        'get_pins',
        'online_ping',
        'online_status',
        'view_once',
        'delete_message',
        'forward',
        'talk_signal',
        'talk_signals',
    ];
    if (in_array($action, $authReq, true) && !$me) {
        json_out(['ok' => false, 'error' => 'Not authenticated.'], 401);
    }

    if ($action === 'online_ping') {
        ping_online($me['username']);
        json_out(['ok' => true, 'server_time' => time()]);
    }

    if ($action === 'online_status') {
        $users = array_keys(array_filter(jload(ONLINE_FILE), fn($t) => (time() - $t) <= ONLINE_TTL));
        json_out(['ok' => true, 'online' => $users]);
    }

    if ($action === 'search') {
        ping_online($me['username']);
        $q = strtolower(trim($_GET['q'] ?? ''));
        if (strlen($q) < 1) {
            json_out(['ok' => true, 'results' => []]);
        }
        $users = jload(USERS_FILE);
        $results = [];
        foreach ($users as $user) {
            if ($user['username'] === $me['username']) {
                continue;
            }
            if (str_contains($user['username'], $q) || str_contains(strtolower($user['display']), $q)) {
                $results[] = [
                    'username' => $user['username'],
                    'display' => $user['display'],
                    'bio' => $user['bio'] ?? '',
                    'photo' => $user['photo'] ?? '',
                    'online' => is_online($user['username']),
                ];
            }
        }
        json_out(['ok' => true, 'results' => array_slice($results, 0, 20)]);
    }

    if ($action === 'contacts') {
        ping_online($me['username']);
        $users = jload(USERS_FILE);
        $myname = $me['username'];
        $contacts = [];

        $savedKey = saved_key($myname);
        $savedMessages = load_msgs($savedKey);
        $savedLast = end($savedMessages) ?: null;
        $contacts[] = [
            'username' => '__saved__',
            'display' => 'Saved Messages',
            'last_msg' => $savedLast,
            'unread' => 0,
            'is_saved' => true,
            'photo' => '',
            'online' => false,
        ];

        foreach (scandir(MSGS_DIR) as $file) {
            if (!str_ends_with($file, '.json')) {
                continue;
            }
            $key = str_replace('.json', '', $file);
            if (str_starts_with($key, 'saved__')) {
                continue;
            }
            $parts = explode('__', $key);
            if (count($parts) !== 2 || !in_array($myname, $parts, true)) {
                continue;
            }
            $other = $parts[0] === $myname ? $parts[1] : $parts[0];
            if (!isset($users[$other])) {
                continue;
            }
            $messages = load_msgs($key);
            $last = end($messages);
            $unread = 0;
            foreach ($messages as $message) {
                if (($message['to'] ?? '') === $myname && empty($message['read'])) {
                    $unread++;
                }
            }
            $contacts[] = [
                'username' => $other,
                'display' => $users[$other]['display'],
                'last_msg' => $last ?: null,
                'unread' => $unread,
                'photo' => $users[$other]['photo'] ?? '',
                'online' => is_online($other),
            ];
        }

        usort($contacts, fn($a, $b) => ($b['last_msg']['time'] ?? 0) <=> ($a['last_msg']['time'] ?? 0));
        json_out(['ok' => true, 'contacts' => $contacts]);
    }

    if ($action === 'messages') {
        ping_online($me['username']);
        $other = strtolower(trim($_GET['with'] ?? ''));
        $since = (int)($_GET['since'] ?? 0);
        $before = (int)($_GET['before'] ?? 0);
        $beforeId = trim((string)($_GET['before_id'] ?? ''));
        $limit = min(200, max(1, (int)($_GET['limit'] ?? 80)));
        $ids = array_values(array_filter(array_map('trim', explode(',', (string)($_GET['ids'] ?? '')))));
        $myname = $me['username'];
        if ($other === '') {
            json_out(['ok' => false, 'error' => 'Missing user.']);
        }

        $key = $other === '__saved__' ? saved_key($myname) : conv_key($myname, $other);
        $messages = load_msgs($key);
        $changed = false;

        foreach ($messages as &$message) {
            if (($message['to'] ?? '') === $myname && empty($message['read'])) {
                $message['read'] = time();
                $changed = true;
            }
        }
        unset($message);

        if ($other !== '__saved__') {
            foreach ($messages as &$message) {
                if (($message['from'] ?? '') === $other && empty($message['delivered'])) {
                    $message['delivered'] = time();
                    $changed = true;
                }
            }
            unset($message);
        }

        if ($changed) {
            save_msgs($key, $messages);
        }

        $visible = [];
        foreach ($messages as $message) {
            if (in_array($myname, $message['deleted_by'] ?? [], true)) {
                continue;
            }
            $visible[] = $message;
        }

        if ($ids) {
            $wanted = array_flip($ids);
            $out = array_values(array_filter($visible, fn($message) => isset($wanted[(string)($message['id'] ?? '')])));
            json_out(['ok' => true, 'messages' => $out, 'server_time' => time(), 'has_more' => false]);
        }

        if ($beforeId !== '') {
            $filtered = [];
            foreach ($visible as $message) {
                if ((string)($message['id'] ?? '') === $beforeId) {
                    break;
                }
                $filtered[] = $message;
            }
        } else {
            $filtered = [];
            foreach ($visible as $message) {
                $msgTime = (int)($message['time'] ?? 0);
                if ($before > 0) {
                    if ($msgTime < $before) {
                        $filtered[] = $message;
                    }
                } elseif ($msgTime > $since) {
                    $filtered[] = $message;
                }
            }
        }

        $hasMore = false;
        if ($beforeId !== '' || $before > 0 || $since <= 0) {
            $hasMore = count($filtered) > $limit;
            $filtered = array_slice($filtered, -$limit);
        }

        json_out(['ok' => true, 'messages' => $filtered, 'server_time' => time(), 'has_more' => $hasMore]);
    }

    if ($action === 'send') {
        $to = strtolower(trim($_POST['to'] ?? ''));
        $text = trim($_POST['text'] ?? '');
        $myname = $me['username'];
        $users = jload(USERS_FILE);
        if ($to !== '__saved__' && !isset($users[$to])) {
            json_out(['ok' => false, 'error' => 'Unknown recipient.']);
        }
        if ($text === '') {
            json_out(['ok' => false, 'error' => 'Empty message.']);
        }
        $key = $to === '__saved__' ? saved_key($myname) : conv_key($myname, $to);
        $message = ['id' => uniqid('m', true), 'from' => $myname, 'to' => $to, 'text' => $text, 'time' => time(), 'reactions' => []];
        $replyId = trim($_POST['reply_to'] ?? '');
        if ($replyId !== '') {
            foreach (load_msgs($key) as $old) {
                if (($old['id'] ?? '') === $replyId && empty($old['deleted'])) {
                    $message['reply'] = msg_preview($old);
                    break;
                }
            }
        }
        push_msg($key, $message);
        json_out(['ok' => true, 'message' => $message]);
    }

    if ($action === 'file_upload') {
        $to = strtolower(trim($_POST['to'] ?? ''));
        $myname = $me['username'];
        $users = jload(USERS_FILE);
        if ($to !== '__saved__' && !isset($users[$to])) {
            json_out(['ok' => false, 'error' => 'Unknown recipient.']);
        }
        if (empty($_FILES['files']['name'][0])) {
            json_out(['ok' => false, 'error' => 'No files.']);
        }

        $files = $_FILES['files'];
        $once = !empty($_POST['once']) && can_use_once_upload($files) && $to !== '__saved__';
        $voice = !empty($_POST['voice']);
        $maxBytes = MAX_FILE_MB * 1024 * 1024;
        $key = $to === '__saved__' ? saved_key($myname) : conv_key($myname, $to);
        $out = [];
        $count = count($files['name']);

        for ($i = 0; $i < $count; $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK || $files['size'][$i] > $maxBytes) {
                continue;
            }
            $orig = $files['name'][$i];
            $mime = $files['type'][$i] ?: 'application/octet-stream';
            $ext = pathinfo($orig, PATHINFO_EXTENSION);
            $stored = bin2hex(random_bytes(10)) . ($ext ? '.' . $ext : '');
            if (move_uploaded_file($files['tmp_name'][$i], UPLOADS_DIR . '/' . $stored)) {
                $message = [
                    'id' => uniqid('f', true),
                    'from' => $myname,
                    'to' => $to,
                    'type' => 'file',
                    'origname' => $orig,
                    'filename' => $stored,
                    'mime' => $mime,
                    'size' => $files['size'][$i],
                    'time' => time(),
                    'reactions' => [],
                    'once' => $once,
                    'voice' => $voice && str_starts_with($mime, 'audio/'),
                ];
                push_msg($key, $message);
                $out[] = $message;
            }
        }
        json_out(['ok' => true, 'messages' => $out]);
    }

    if ($action === 'delete_message') {
        $to = strtolower(trim($_POST['to'] ?? ''));
        $mid = $_POST['mid'] ?? '';
        $myname = $me['username'];
        $key = $to === '__saved__' ? saved_key($myname) : conv_key($myname, $to);
        $messages = load_msgs($key);
        $changed = false;

        foreach ($messages as &$message) {
            if (($message['id'] ?? '') !== $mid) {
                continue;
            }
            if (($message['from'] ?? '') === $myname || $to === '__saved__') {
                if (($message['type'] ?? '') === 'file' && !empty($message['filename'])) {
                    @unlink(UPLOADS_DIR . '/' . basename((string)$message['filename']));
                }
                $message['deleted'] = time();
                $message['text'] = '';
                $message['filename'] = null;
                $message['origname'] = '';
                $message['reactions'] = [];
            } else {
                $message['deleted_by'] = array_values(array_unique(array_merge($message['deleted_by'] ?? [], [$myname])));
            }
            $changed = true;
            break;
        }
        unset($message);

        if ($changed) {
            save_msgs($key, $messages);
        }
        json_out(['ok' => $changed]);
    }

    if ($action === 'forward') {
        $fromChat = strtolower(trim($_POST['from_chat'] ?? ''));
        $to = strtolower(trim($_POST['to'] ?? ''));
        $mid = $_POST['mid'] ?? '';
        $myname = $me['username'];
        $users = jload(USERS_FILE);
        if ($to !== '__saved__' && !isset($users[$to])) {
            json_out(['ok' => false, 'error' => 'Unknown recipient.']);
        }
        $sourceKey = $fromChat === '__saved__' ? saved_key($myname) : conv_key($myname, $fromChat);
        $source = null;
        foreach (load_msgs($sourceKey) as $message) {
            if (($message['id'] ?? '') === $mid && empty($message['deleted'])) {
                $source = $message;
                break;
            }
        }
        if (!$source) {
            json_out(['ok' => false, 'error' => 'Message unavailable.']);
        }
        $key = $to === '__saved__' ? saved_key($myname) : conv_key($myname, $to);
        $message = [
            'id' => uniqid('m', true),
            'from' => $myname,
            'to' => $to,
            'text' => $source['text'] ?? ($source['origname'] ?? ''),
            'time' => time(),
            'reactions' => [],
            'forwarded' => true,
            'forwarded_from' => $source['from'] ?? '',
        ];
        if (($source['type'] ?? '') === 'file' && !empty($source['filename'])) {
            $src = UPLOADS_DIR . '/' . basename((string)$source['filename']);
            $ext = pathinfo((string)$source['filename'], PATHINFO_EXTENSION);
            $stored = bin2hex(random_bytes(10)) . ($ext ? '.' . $ext : '');
            if (is_file($src) && copy($src, UPLOADS_DIR . '/' . $stored)) {
                $message += [
                    'type' => 'file',
                    'origname' => $source['origname'] ?? 'file',
                    'filename' => $stored,
                    'mime' => $source['mime'] ?? 'application/octet-stream',
                    'size' => $source['size'] ?? filesize(UPLOADS_DIR . '/' . $stored),
                    'voice' => !empty($source['voice']),
                ];
            }
        }
        push_msg($key, $message);
        json_out(['ok' => true, 'message' => $message]);
    }

    if ($action === 'talk_signal') {
        $to = strtolower(trim($_POST['to'] ?? ''));
        $type = trim($_POST['type'] ?? '');
        $payload = $_POST['payload'] ?? '{}';
        $users = jload(USERS_FILE);
        if (!isset($users[$to]) || $to === $me['username']) {
            json_out(['ok' => false, 'error' => 'Unknown recipient.']);
        }
        $signals = jload(SIGNALS_FILE);
        $signals[] = [
            'id' => uniqid('s', true),
            'from' => $me['username'],
            'to' => $to,
            'type' => $type,
            'payload' => json_decode($payload, true) ?: [],
            'time' => time(),
        ];
        $signals = array_values(array_filter($signals, fn($s) => (time() - ($s['time'] ?? 0)) < 120));
        jsave(SIGNALS_FILE, $signals);
        json_out(['ok' => true]);
    }

    if ($action === 'talk_signals') {
        $since = (int)($_GET['since'] ?? 0);
        $signals = jload(SIGNALS_FILE);
        $out = array_values(array_filter($signals, fn($s) => ($s['to'] ?? '') === $me['username'] && ($s['time'] ?? 0) >= $since));
        json_out(['ok' => true, 'signals' => $out, 'server_time' => time()]);
    }

    if ($action === 'view_once') {
        $other = strtolower(trim($_POST['with'] ?? ''));
        $mid = $_POST['mid'] ?? '';
        $myname = $me['username'];

        if ($other === '' || $other === '__saved__' || $mid === '') {
            json_out(['ok' => false, 'error' => 'Invalid request.'], 400);
        }

        $key = conv_key($myname, $other);
        $messages = load_msgs($key);
        $payload = null;
        $changed = false;

        foreach ($messages as &$message) {
            if (($message['id'] ?? '') !== $mid || empty($message['once'])) {
                continue;
            }
            if (($message['to'] ?? '') !== $myname) {
                json_out(['ok' => false, 'error' => 'Not allowed.'], 403);
            }
            if (!empty($message['viewed'])) {
                json_out(['ok' => false, 'error' => 'Media already viewed.'], 410);
            }

            $path = UPLOADS_DIR . '/' . basename((string)($message['filename'] ?? ''));
            if (!is_file($path)) {
                json_out(['ok' => false, 'error' => 'Media unavailable.'], 404);
            }

            $bytes = file_get_contents($path);
            if ($bytes === false) {
                json_out(['ok' => false, 'error' => 'Media unavailable.'], 404);
            }

            $payload = [
                'mime' => $message['mime'] ?? 'application/octet-stream',
                'origname' => $message['origname'] ?? 'media',
                'data' => base64_encode($bytes),
            ];
            $message['viewed'] = time();
            $message['deleted'] = time();
            $message['filename'] = null;
            $changed = true;
            @unlink($path);
            break;
        }
        unset($message);

        if (!$payload) {
            json_out(['ok' => false, 'error' => 'Media unavailable.'], 404);
        }
        if ($changed) {
            save_msgs($key, $messages);
        }
        json_out(['ok' => true] + $payload);
    }

    if ($action === 'upload_photo') {
        if (empty($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            json_out(['ok' => false, 'error' => 'No photo.']);
        }
        $file = $_FILES['photo'];
        if (!str_starts_with($file['type'] ?? '', 'image/')) {
            json_out(['ok' => false, 'error' => 'Must be an image.']);
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            json_out(['ok' => false, 'error' => 'Max 5MB.']);
        }
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $stored = 'avatar_' . $me['username'] . ($ext ? '.' . $ext : '');
        if (!move_uploaded_file($file['tmp_name'], UPLOADS_DIR . '/' . $stored)) {
            json_out(['ok' => false, 'error' => 'Upload failed.']);
        }
        $users = jload(USERS_FILE);
        $users[$me['username']]['photo'] = $stored;
        jsave(USERS_FILE, $users);
        json_out(['ok' => true, 'photo' => $stored]);
    }

    if ($action === 'update_profile') {
        $myname = $me['username'];
        $users = jload(USERS_FILE);
        $newUsername = strtolower(trim($_POST['username'] ?? $myname));
        $newDisplay = trim($_POST['display'] ?? $me['display']);
        $newBio = trim($_POST['bio'] ?? ($me['bio'] ?? ''));
        $newPassword = trim($_POST['password'] ?? '');

        if ($newUsername !== $myname) {
            if (!preg_match('/^[a-z0-9_]{3,30}$/', $newUsername)) {
                json_out(['ok' => false, 'error' => 'Invalid username.']);
            }
            if (isset($users[$newUsername])) {
                json_out(['ok' => false, 'error' => 'Username taken.']);
            }
            $users[$newUsername] = $users[$myname];
            $users[$newUsername]['username'] = $newUsername;
            unset($users[$myname]);
            $sid = $_COOKIE[COOKIE_SID] ?? '';
            $sessions = jload(SESSIONS_FILE);
            if ($sid && isset($sessions[$sid])) {
                $sessions[$sid]['username'] = $newUsername;
                jsave(SESSIONS_FILE, $sessions);
            }
            $myname = $newUsername;
        }

        $users[$myname]['display'] = $newDisplay ?: $myname;
        $users[$myname]['bio'] = $newBio;
        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                json_out(['ok' => false, 'error' => 'Password min 6 chars.']);
            }
            $users[$myname]['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        jsave(USERS_FILE, $users);
        json_out([
            'ok' => true,
            'username' => $myname,
            'display' => $users[$myname]['display'],
            'bio' => $newBio,
            'photo' => $users[$myname]['photo'] ?? '',
        ]);
    }

    if ($action === 'react') {
        $to = strtolower(trim($_POST['to'] ?? ''));
        $mid = $_POST['mid'] ?? '';
        $emoji = $_POST['emoji'] ?? '';
        $myname = $me['username'];
        $key = $to === '__saved__' ? saved_key($myname) : conv_key($myname, $to);
        $messages = load_msgs($key);
        foreach ($messages as &$message) {
            if (($message['id'] ?? '') !== $mid) {
                continue;
            }
            if (!isset($message['reactions'])) {
                $message['reactions'] = [];
            }
            if (!isset($message['reactions'][$emoji])) {
                $message['reactions'][$emoji] = [];
            }
            $idx = array_search($myname, $message['reactions'][$emoji], true);
            if ($idx !== false) {
                array_splice($message['reactions'][$emoji], $idx, 1);
                if (empty($message['reactions'][$emoji])) {
                    unset($message['reactions'][$emoji]);
                }
            } else {
                $message['reactions'][$emoji][] = $myname;
            }
            break;
        }
        unset($message);
        save_msgs($key, $messages);
        json_out(['ok' => true]);
    }

    if ($action === 'pin') {
        $to = strtolower(trim($_POST['to'] ?? ''));
        $mid = $_POST['mid'] ?? '';
        $scope = $_POST['scope'] ?? 'me';
        $myname = $me['username'];
        $key = $to === '__saved__' ? saved_key($myname) : conv_key($myname, $to);
        $messages = load_msgs($key);
        $pinned = null;
        foreach ($messages as $message) {
            if (($message['id'] ?? '') === $mid) {
                $pinned = $message;
                break;
            }
        }
        if (!$pinned) {
            json_out(['ok' => false, 'error' => 'Not found.']);
        }
        $pins = jload(PINS_FILE);
        if (!isset($pins[$myname])) {
            $pins[$myname] = [];
        }
        $pins[$myname] = array_values(array_filter($pins[$myname], fn($pin) => !($pin['mid'] === $mid && $pin['conv'] === $key)));
        $pins[$myname][] = ['mid' => $mid, 'conv' => $key, 'scope' => $scope, 'pinned_at' => time(), 'message' => $pinned];
        if ($scope === 'both' && $to !== '__saved__') {
            if (!isset($pins[$to])) {
                $pins[$to] = [];
            }
            $pins[$to] = array_values(array_filter($pins[$to], fn($pin) => !($pin['mid'] === $mid && $pin['conv'] === $key)));
            $pins[$to][] = ['mid' => $mid, 'conv' => $key, 'scope' => $scope, 'pinned_at' => time(), 'message' => $pinned];
        }
        jsave(PINS_FILE, $pins);
        json_out(['ok' => true]);
    }

    if ($action === 'unpin') {
        $mid = $_POST['mid'] ?? '';
        $myname = $me['username'];
        $pins = jload(PINS_FILE);
        if (isset($pins[$myname])) {
            $pins[$myname] = array_values(array_filter($pins[$myname], fn($pin) => $pin['mid'] !== $mid));
        }
        jsave(PINS_FILE, $pins);
        json_out(['ok' => true]);
    }

    if ($action === 'get_pins') {
        $conv = $_GET['conv'] ?? '';
        $myname = $me['username'];
        $pins = jload(PINS_FILE);
        $myPins = $pins[$myname] ?? [];
        if ($conv) {
            $myPins = array_values(array_filter($myPins, fn($pin) => $pin['conv'] === $conv));
        }
        json_out(['ok' => true, 'pins' => $myPins]);
    }
}

function serve_download(?array $me): void {
    if (!$me) {
        http_response_code(403);
        exit;
    }

    $safe = basename((string)($_GET['dl'] ?? ''));
    $path = UPLOADS_DIR . '/' . $safe;
    if (!is_file($path)) {
        http_response_code(404);
        exit;
    }

    $inline = isset($_GET['inline']);
    $originalName = $safe;
    foreach (scandir(MSGS_DIR) as $file) {
        if (!str_ends_with($file, '.json')) {
            continue;
        }
        foreach (load_msgs(str_replace('.json', '', basename($file))) as $message) {
            if (($message['filename'] ?? '') === $safe) {
                $originalName = $message['origname'] ?? $safe;
                break 2;
            }
        }
    }

    $mime = mime_content_type($path) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . addslashes($originalName) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
