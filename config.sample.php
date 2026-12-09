<?php
// Merit Queue App — configuration
// SECURITY: Change the admin password before deploying!
// Copy this file to config.php, then edit ADMIN_PASSWORD below.

define('ADMIN_PASSWORD', 'CHANGE_ME'); // <-- CHANGE THIS before going live
define('DATA_FILE', __DIR__ . '/data/requests.json');
define('SUPPORT_URL', 'https://www.supportkori.com/mhasanm828');

// Telegram alerts — Hasan fills these in himself in this file.
// Bot token from @BotFather, chat ID = your Telegram user/group ID.
// NEVER share the bot token in chat. Leave both empty to disable alerts.
define('TELEGRAM_BOT_TOKEN', '');
define('TELEGRAM_CHAT_ID', '');

/**
 * Send a text message via the Telegram bot.
 * Silent no-op (returns false) when token/chat ID are not configured.
 */
function tg_send($text) {
    if (TELEGRAM_BOT_TOKEN === '' || TELEGRAM_CHAT_ID === '') return false;
    $url = 'https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN . '/sendMessage';
    $post = ['chat_id' => TELEGRAM_CHAT_ID, 'text' => $text];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        curl_close($ch);
        return $res !== false;
    }
    $ctx = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query($post),
        'timeout' => 10,
    ]]);
    return file_get_contents($url, false, $ctx) !== false;
}

// Max field lengths (characters)
define('MAX_NAME_LEN', 100);
define('MAX_COLLEGE_LEN', 150);
define('MAX_DEPT_LEN', 100);

/** Convert 0-9 digits in a string to Bangla digits. */
function bn_digits($s) {
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['০','১','২','৩','৪','৫','৬','৭','৮','৯'],
        (string)$s
    );
}

/** Mask a registration number for public display: 2421******324 */
function mask_reg($reg) {
    $reg = (string)$reg;
    if (strlen($reg) !== 11) return '***********';
    return substr($reg, 0, 4) . '******' . substr($reg, 8, 3);
}

/**
 * Normalize a phone number: strip spaces and hyphens, keep a leading +.
 * Returns the normalized string ('' if input was empty).
 */
function normalize_phone($phone) {
    $phone = trim((string)$phone);
    $phone = str_replace([' ', '-'], '', $phone);
    return $phone;
}

/** Loose phone validation: empty is OK; otherwise optional + then 10-15 digits. */
function valid_phone($phone) {
    if ($phone === '') return true;
    return (bool)preg_match('/^\+?[0-9]{10,15}$/', $phone);
}

/** Bangla label for a status key. */
function status_label($status) {
    $map = [
        'pending'     => 'অপেক্ষায়',
        'in_progress' => 'কাজ চলছে',
        'completed'   => 'সম্পন্ন',
    ];
    return $map[$status] ?? 'অপেক্ষায়';
}

/** Read all entries (shared lock). Returns array. */
function load_requests() {
    if (!file_exists(DATA_FILE)) return [];
    $fp = fopen(DATA_FILE, 'r');
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Atomically update entries with file locking.
 * $fn receives the array by reference and may modify it; it must
 * return true to save, false to abort without writing.
 */
function update_requests(callable $fn) {
    $fp = fopen(DATA_FILE, 'c+');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    $raw = stream_get_contents($fp);
    $data = json_decode($raw, true);
    if (!is_array($data)) $data = [];
    $save = $fn($data);
    if ($save) {
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($fp);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

/** Count entries by status. */
function count_stats($entries) {
    $stats = ['total' => 0, 'completed' => 0, 'in_progress' => 0, 'pending' => 0];
    foreach ($entries as $e) {
        $stats['total']++;
        $s = $e['status'] ?? 'pending';
        if (isset($stats[$s])) $stats[$s]++;
    }
    return $stats;
}
