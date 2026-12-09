<?php
// Marquee text for the merit-queue public page.
// Stored in data/marquee.json so Hasan can edit it from the admin panel.
// Empty text = no marquee shown.
define('MARQUEE_FILE', __DIR__ . '/data/marquee.json');
define('MARQUEE_MAX_LEN', 300);

/** Read the current marquee text ('' when none set). */
function load_marquee() {
    if (!is_file(MARQUEE_FILE)) return '';
    $j = json_decode(file_get_contents(MARQUEE_FILE), true);
    return is_array($j) ? (string)($j['text'] ?? '') : '';
}

/** Save the marquee text (max 300 chars, '' hides the marquee). */
function save_marquee($text) {
    $text = trim((string)$text);
    if (mb_strlen($text, 'UTF-8') > MARQUEE_MAX_LEN) $text = mb_substr($text, 0, MARQUEE_MAX_LEN, 'UTF-8');
    $dir = dirname(MARQUEE_FILE);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fp = fopen(MARQUEE_FILE, 'c');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(['text' => $text], JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}
