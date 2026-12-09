<?php
// Admin-only comments / updates for the merit-queue public page.
// Only the admin can write, edit or delete these (from admin.php).
// The public page only READS them, inside a pop-up — no public write form.
// Stored in data/comments.json.
define('COMMENTS_FILE', __DIR__ . '/data/comments.json');
define('COMMENT_MAX_LEN', 500);

/** Read all comments as an array (oldest first; callers reverse for newest first). */
function load_comments() {
    if (!is_file(COMMENTS_FILE)) return [];
    $j = json_decode(file_get_contents(COMMENTS_FILE), true);
    return is_array($j) ? $j : [];
}

/** Internal: write the whole comments array under an exclusive lock. */
function write_comments($data) {
    $dir = dirname(COMMENTS_FILE);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fp = fopen(COMMENTS_FILE, 'c');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

/** Add a comment. Returns the new id (int) or false on failure. */
function add_comment($text) {
    $text = trim((string)$text);
    if ($text === '') return false;
    $text = mb_substr($text, 0, COMMENT_MAX_LEN, 'UTF-8');
    $list = load_comments();
    $max = 0;
    foreach ($list as $c) $max = max($max, (int)($c['id'] ?? 0));
    $id = $max + 1;
    $list[] = [
        'id'         => $id,
        'text'       => $text,
        'created_at' => date('Y-m-d H:i:s'),
    ];
    return write_comments($list) ? $id : false;
}

/** Edit a comment's text. Returns true when the id was found and saved. */
function update_comment($id, $text) {
    $id = (int)$id;
    $text = trim((string)$text);
    if ($text === '') return false;
    $text = mb_substr($text, 0, COMMENT_MAX_LEN, 'UTF-8');
    $list = load_comments();
    $found = false;
    foreach ($list as &$c) {
        if ((int)($c['id'] ?? 0) === $id) {
            $c['text'] = $text;
            $c['updated_at'] = date('Y-m-d H:i:s');
            $found = true;
            break;
        }
    }
    unset($c);
    return $found ? write_comments($list) : false;
}

/** Delete a comment. Returns true when the id was found and removed. */
function delete_comment($id) {
    $id = (int)$id;
    $list = load_comments();
    $found = false;
    foreach ($list as $i => $c) {
        if ((int)($c['id'] ?? 0) === $id) {
            unset($list[$i]);
            $found = true;
            break;
        }
    }
    return $found ? write_comments($list) : false;
}
