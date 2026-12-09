<?php
// Site settings for the merit-queue app (admin-editable, no config.php edit needed).
// Stored in data/settings.json so the admin panel can change them.
// config.php is never touched by these functions.
define('SETTINGS_FILE', __DIR__ . '/data/settings.json');

/** Default settings (used when the file is missing or a key is absent). */
function default_settings() {
    return [
        // Admin contact number for the bottom WhatsApp button (wa.me format, no +).
        'whatsapp_number' => '8801723477809',
        // Text on the bottom WhatsApp button.
        'whatsapp_button_text' => 'WhatsApp-এ মেসেজ করুন',
        // Prefilled message sent with the WhatsApp chat link.
        'whatsapp_message' => 'আসসালামু আলাইকুম, আমার মেধা তালিকা সম্পর্কে জানতে চাই।',
        // Info/contact text shown at the bottom of the public page.
        'contact_text' => 'তথ্য ভুল থাকলে বা সাহায্য লাগলে অ্যাডমিনকে WhatsApp-এ মেসেজ করুন — শুধু মেসেজ, কল নয়।',
        // Facebook Page shown in the bottom contact card.
        'facebook_page_name' => 'Hasan Mahmud',
        'facebook_page_url' => 'https://www.facebook.com/profile.php?id=61597322101132',
    ];
}

/**
 * Normalize a number to wa.me format (8801XXXXXXXXX).
 * Accepts 8801..., 01... or +8801... Returns '' when it is not a valid BD mobile.
 */
function settings_wa_number($phone) {
    $d = preg_replace('/\D+/', '', (string)$phone);
    if (strpos($d, '880') === 0) {
        $d = substr($d, 3);
    } elseif (strpos($d, '01') === 0) {
        $d = substr($d, 1);
    } else {
        return '';
    }
    if (!preg_match('/^1[3-9]\d{8}$/', $d)) return '';
    return '880' . $d;
}

/** Read settings merged over the defaults (array). */
function load_settings() {
    $s = default_settings();
    if (is_file(SETTINGS_FILE)) {
        $j = json_decode(file_get_contents(SETTINGS_FILE), true);
        if (is_array($j)) {
            foreach ($s as $k => $v) {
                if (isset($j[$k]) && is_string($j[$k]) && trim($j[$k]) !== '') {
                    $s[$k] = $j[$k];
                }
            }
        }
    }
    // Keep the stored number valid; fall back to the default when it is not.
    if (settings_wa_number($s['whatsapp_number']) === '') {
        $s['whatsapp_number'] = default_settings()['whatsapp_number'];
    }
    // Keep the stored Facebook URL valid; fall back to the default when it is not.
    $fbu = trim((string)$s['facebook_page_url']);
    if ($fbu === '' || (strpos($fbu, 'http://') !== 0 && strpos($fbu, 'https://') !== 0)) {
        $s['facebook_page_url'] = default_settings()['facebook_page_url'];
    }
    return $s;
}

/** WhatsApp number in local readable form (01723477809) for display. */
function settings_display_number() {
    $s = load_settings();
    $d = preg_replace('/\D+/', '', (string)$s['whatsapp_number']);
    if (strpos($d, '880') === 0) return '0' . substr($d, 3);
    return $d;
}

/**
 * Save settings. Validates lengths and the number.
 * Invalid or empty inputs keep the previously saved value; the default is
 * used only when no value was ever saved. Returns true on success.
 */
function save_settings($input) {
    $s = load_settings();
    $num = settings_wa_number($input['whatsapp_number'] ?? '');
    if ($num !== '') $s['whatsapp_number'] = $num;
    $btn = trim((string)($input['whatsapp_button_text'] ?? ''));
    if ($btn !== '') $s['whatsapp_button_text'] = mb_substr($btn, 0, 100, 'UTF-8');
    $msg = trim((string)($input['whatsapp_message'] ?? ''));
    if ($msg !== '') $s['whatsapp_message'] = mb_substr($msg, 0, 300, 'UTF-8');
    $ct = trim((string)($input['contact_text'] ?? ''));
    if ($ct !== '') $s['contact_text'] = mb_substr($ct, 0, 300, 'UTF-8');
    $fbn = trim((string)($input['facebook_page_name'] ?? ''));
    if ($fbn !== '') $s['facebook_page_name'] = mb_substr($fbn, 0, 100, 'UTF-8');
    $fbu = trim((string)($input['facebook_page_url'] ?? ''));
    if ($fbu !== '' && (strpos($fbu, 'http://') === 0 || strpos($fbu, 'https://') === 0)) {
        $s['facebook_page_url'] = mb_substr($fbu, 0, 300, 'UTF-8');
    }

    $dir = dirname(SETTINGS_FILE);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fp = fopen(SETTINGS_FILE, 'c');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

/** Full wa.me chat link for the admin contact button ('' when misconfigured). */
function admin_whatsapp_link() {
    $s = load_settings();
    $num = settings_wa_number($s['whatsapp_number']);
    if ($num === '') return '';
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($s['whatsapp_message']);
}
