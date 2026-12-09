<?php
// Trash for the merit-queue admin panel.
// Deleted entries are moved here instead of being erased:
// the public page never sees them, only the admin does.
// An entry can be restored from trash or deleted permanently.
define('TRASH_FILE', __DIR__ . '/data/trash.json');

/** Read all trashed entries (array). */
function load_trash() {
    if (!is_file(TRASH_FILE)) return [];
    $j = json_decode(file_get_contents(TRASH_FILE), true);
    return is_array($j) ? $j : [];
}

/**
 * Atomically update trashed entries with file locking.
 * $fn receives the array by reference; return true to save.
 */
function update_trash(callable $fn) {
    $fp = fopen(TRASH_FILE, 'c+');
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
