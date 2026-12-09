<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/marquee.php';
require_once __DIR__ . '/trash.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/comments.php';
session_start();

$login_error = '';
$action_msg = '';

// CSRF token for admin actions
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

function check_csrf() {
    return isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
}

// Normalize a Bangladeshi mobile number to wa.me format (8801XXXXXXXXX).
// Returns '' when the number does not look like a valid BD mobile.
function wa_number($phone) {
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

// Logout
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}

// Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'login') {
    $pw = (string)($_POST['password'] ?? '');
    if (hash_equals(ADMIN_PASSWORD, $pw)) {
        $_SESSION['admin'] = true;
        session_regenerate_id(true);
        header('Location: admin.php');
        exit;
    }
    $login_error = 'ভুল পাসওয়ার্ড।';
}

$logged_in = !empty($_SESSION['admin']);

// Admin actions (login required)
if ($logged_in && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = $_POST['form'] ?? '';
    if (!check_csrf()) {
        $action_msg = 'অনুরোধটি যাচাই করা যায়নি (CSRF)। আবার চেষ্টা করুন।';
    } elseif ($form === 'status') {
        $serial = (int)($_POST['serial'] ?? 0);
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            $action_msg = 'অবৈধ স্ট্যাটাস।';
        } else {
            $done = false;
            update_requests(function (&$data) use ($serial, $status, &$done) {
                foreach ($data as &$e) {
                    if ((int)($e['serial'] ?? 0) === $serial) {
                        $e['status'] = $status;
                        $done = true;
                        break;
                    }
                }
                return $done;
            });
            $action_msg = $done ? ('সিরিয়াল ' . bn_digits($serial) . ' — স্ট্যাটাস বদলানো হয়েছে।') : 'এন্ট্রি পাওয়া যায়নি।';
        }
    } elseif ($form === 'edit') {
        $serial = (int)($_POST['serial'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $college = trim((string)($_POST['college'] ?? ''));
        $dept = trim((string)($_POST['department'] ?? ''));
        $phone = normalize_phone($_POST['phone'] ?? '');
        $reg = preg_replace('/\D+/', '', (string)($_POST['reg'] ?? ''));
        $status = $_POST['status'] ?? '';
        if ($name === '' || $college === '' || $dept === '') {
            $action_msg = 'নাম, কলেজ ও ডিপার্টমেন্ট খালি রাখা যাবে না।';
        } elseif (strlen($reg) !== 11) {
            $action_msg = 'রেজিস্ট্রেশন নম্বর ১১ সংখ্যার হতে হবে।';
        } elseif (!valid_phone($phone)) {
            $action_msg = 'মোবাইল নম্বরটি সঠিক নয়।';
        } elseif (!in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            $action_msg = 'অবৈধ স্ট্যাটাস।';
        } else {
            $done = false; $dup = false;
            update_requests(function (&$data) use ($serial, $name, $college, $dept, $phone, $reg, $status, &$done, &$dup) {
                foreach ($data as $e) {
                    if ((int)($e['serial'] ?? 0) !== $serial && ($e['reg'] ?? '') === $reg) { $dup = true; return false; }
                }
                foreach ($data as &$e) {
                    if ((int)($e['serial'] ?? 0) === $serial) {
                        $e['name'] = mb_substr($name, 0, MAX_NAME_LEN, 'UTF-8');
                        $e['college'] = mb_substr($college, 0, MAX_COLLEGE_LEN, 'UTF-8');
                        $e['department'] = mb_substr($dept, 0, MAX_DEPT_LEN, 'UTF-8');
                        $e['phone'] = $phone;
                        $e['reg'] = $reg;
                        $e['status'] = $status;
                        $done = true;
                        break;
                    }
                }
                return $done;
            });
            $action_msg = $dup ? 'এই রেজিস্ট্রেশন নম্বর অন্য একটি এন্ট্রিতে আছে।' : ($done ? ('সিরিয়াল ' . bn_digits($serial) . ' — তথ্য আপডেট হয়েছে।') : 'এন্ট্রি পাওয়া যায়নি।');
        }
    } elseif ($form === 'trash') {
        $serial = (int)($_POST['serial'] ?? 0);
        $moved = null;
        update_requests(function (&$data) use ($serial, &$moved) {
            foreach ($data as $i => $e) {
                if ((int)($e['serial'] ?? 0) === $serial) {
                    $moved = $e;
                    unset($data[$i]);
                    $data = array_values($data);
                    return true;
                }
            }
            return false;
        });
        if ($moved !== null) {
            $moved['deleted_at'] = date('Y-m-d H:i:s');
            update_trash(function (&$trash) use ($moved) {
                $trash[] = $moved;
                return true;
            });
            $action_msg = 'সিরিয়াল ' . bn_digits($serial) . ' ট্র্যাশে পাঠানো হয়েছে। পাবলিক পেজে আর দেখাবে না।';
        } else {
            $action_msg = 'এন্ট্রি পাওয়া যায়নি।';
        }
    } elseif ($form === 'restore') {
        $serial = (int)($_POST['serial'] ?? 0);
        $restored = null;
        update_trash(function (&$trash) use ($serial, &$restored) {
            foreach ($trash as $i => $e) {
                if ((int)($e['serial'] ?? 0) === $serial) {
                    $restored = $e;
                    unset($trash[$i]);
                    $trash = array_values($trash);
                    return true;
                }
            }
            return false;
        });
        if ($restored !== null) {
            unset($restored['deleted_at']);
            update_requests(function (&$data) use ($restored) {
                $data[] = $restored;
                usort($data, function ($a, $b) { return (int)($a['serial'] ?? 0) - (int)($b['serial'] ?? 0); });
                return true;
            });
            $action_msg = 'সিরিয়াল ' . bn_digits($serial) . ' ফিরিয়ে আনা হয়েছে।';
        } else {
            $action_msg = 'ট্র্যাশে এন্ট্রি পাওয়া যায়নি।';
        }
    } elseif ($form === 'purge') {
        $serial = (int)($_POST['serial'] ?? 0);
        $done = false;
        update_trash(function (&$trash) use ($serial, &$done) {
            foreach ($trash as $i => $e) {
                if ((int)($e['serial'] ?? 0) === $serial) {
                    unset($trash[$i]);
                    $trash = array_values($trash);
                    $done = true;
                    break;
                }
            }
            return $done;
        });
        $action_msg = $done ? ('সিরিয়াল ' . bn_digits($serial) . ' স্থায়ীভাবে মুছে ফেলা হয়েছে।') : 'ট্র্যাশে এন্ট্রি পাওয়া যায়নি।';
    } elseif ($form === 'marquee') {
        $text = trim((string)($_POST['marquee'] ?? ''));
        $action_msg = save_marquee($text) ? 'মার্কির লেখা সংরক্ষণ করা হয়েছে।' : 'সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।';
    } elseif ($form === 'settings') {
        $input = [
            'whatsapp_number' => $_POST['whatsapp_number'] ?? '',
            'whatsapp_button_text' => $_POST['whatsapp_button_text'] ?? '',
            'whatsapp_message' => $_POST['whatsapp_message'] ?? '',
            'contact_text' => $_POST['contact_text'] ?? '',
            'facebook_page_name' => $_POST['facebook_page_name'] ?? '',
            'facebook_page_url' => $_POST['facebook_page_url'] ?? '',
        ];
        $action_msg = save_settings($input) ? 'সেটিংস সংরক্ষণ করা হয়েছে।' : 'সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।';
    } elseif ($form === 'comment_add') {
        $id = add_comment($_POST['comment'] ?? '');
        $action_msg = $id !== false ? 'কমেন্ট যোগ করা হয়েছে — মূল পাতায় দেখাবে।' : 'কমেন্ট লেখা হয়নি।';
    } elseif ($form === 'comment_edit') {
        $cid = (int)($_POST['comment_id'] ?? 0);
        $ok = update_comment($cid, $_POST['comment'] ?? '');
        $action_msg = $ok ? 'কমেন্ট আপডেট হয়েছে।' : 'কমেন্ট পাওয়া যায়নি বা লেখা হয়নি।';
    } elseif ($form === 'comment_delete') {
        $cid = (int)($_POST['comment_id'] ?? 0);
        $ok = delete_comment($cid);
        $action_msg = $ok ? 'কমেন্ট মুছে ফেলা হয়েছে।' : 'কমেন্ট পাওয়া যায়নি।';
    }
}

$entries = $logged_in ? load_requests() : [];
$trash_entries = $logged_in ? load_trash() : [];
$edit_entry = null;
if ($logged_in && isset($_GET['edit'])) {
    $es = (int)$_GET['edit'];
    foreach ($entries as $e) {
        if ((int)($e['serial'] ?? 0) === $es) { $edit_entry = $e; break; }
    }
}
$stats = count_stats($entries);
$settings = $logged_in ? load_settings() : default_settings();
$comments = $logged_in ? load_comments() : [];
$comments_desc = array_reverse($comments);
$edit_comment = null;
if ($logged_in && isset($_GET['edit_comment'])) {
    $cid = (int)$_GET['edit_comment'];
    foreach ($comments as $c) {
        if ((int)($c['id'] ?? 0) === $cid) { $edit_comment = $c; break; }
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>অ্যাডমিন — মেধা তালিকা অনুরোধ</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
  <header class="site-header">
    <div class="eyebrow">জাতীয় বিশ্ববিদ্যালয়</div>
    <h1>অ্যাডমিন প্যানেল</h1>
    <p class="subtitle"><a href="index.php">&larr; মূল পাতায় ফিরুন</a></p>
  </header>

  <?php if (!$logged_in): ?>
    <section class="card">
      <h2>লগইন</h2>
      <?php if ($login_error !== ''): ?>
        <div class="notice notice-error"><?php echo htmlspecialchars($login_error, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endif; ?>
      <form method="post" action="admin.php">
        <input type="hidden" name="form" value="login">
        <label>পাসওয়ার্ড
          <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit" class="btn">লগইন</button>
      </form>
    </section>
  <?php else: ?>
    <?php if ($action_msg !== ''): ?>
      <div class="notice notice-info"><?php echo htmlspecialchars($action_msg, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <section class="stats" aria-label="পরিসংখ্যান">
      <div class="stat"><span class="stat-num"><?php echo bn_digits($stats['total']); ?></span><span class="stat-label">মোট এন্ট্রি</span></div>
      <div class="stat"><span class="stat-num"><?php echo bn_digits($stats['completed']); ?></span><span class="stat-label">সম্পন্ন</span></div>
      <div class="stat"><span class="stat-num"><?php echo bn_digits($stats['in_progress']); ?></span><span class="stat-label">কাজ চলছে</span></div>
      <div class="stat"><span class="stat-num"><?php echo bn_digits($stats['pending']); ?></span><span class="stat-label">অপেক্ষায়</span></div>
    </section>

    <section class="card">
      <h2>মার্কি লেখা</h2>
      <p class="regular-note">মূল পাতার উপরে চলমান লেখা। খালি রাখলে মার্কি দেখাবে না।</p>
      <form method="post" action="admin.php" class="inline-form">
        <input type="hidden" name="form" value="marquee">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="text" name="marquee" maxlength="300" placeholder="মার্কির লেখা লিখুন"
               value="<?php echo htmlspecialchars(load_marquee(), ENT_QUOTES, 'UTF-8'); ?>" style="flex:1; min-width:220px;">
        <button type="submit" class="btn btn-small">সংরক্ষণ করুন</button>
      </form>
    </section>

    <section class="card">
      <h2>সেটিংস — WhatsApp ও যোগাযোগের তথ্য</h2>
      <p class="regular-note">মূল পাতার নিচের WhatsApp বাটন, ফেসবুক পেজ ও যোগাযোগের লেখা এখান থেকে বদলানো যায়। config.php-তে হাত দিতে হবে না।</p>
      <form method="post" action="admin.php">
        <input type="hidden" name="form" value="settings">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
        <label>WhatsApp নম্বর (মেসেজের জন্য)
          <input type="tel" name="whatsapp_number" required value="<?php echo htmlspecialchars($settings['whatsapp_number'], ENT_QUOTES, 'UTF-8'); ?>">
          <small>880 দিয়ে শুরু, যেমন: 8801723477809 — শুধু মেসেজ, কল নয়।</small>
        </label>
        <label>WhatsApp বাটনের লেখা
          <input type="text" name="whatsapp_button_text" maxlength="100" value="<?php echo htmlspecialchars($settings['whatsapp_button_text'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>আগে থেকে লেখা মেসেজ (prefilled)
          <input type="text" name="whatsapp_message" maxlength="300" value="<?php echo htmlspecialchars($settings['whatsapp_message'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>ফেসবুক পেজের নাম
          <input type="text" name="facebook_page_name" maxlength="100" value="<?php echo htmlspecialchars($settings['facebook_page_name'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>ফেসবুক পেজের লিংক
          <input type="url" name="facebook_page_url" maxlength="300" value="<?php echo htmlspecialchars($settings['facebook_page_url'], ENT_QUOTES, 'UTF-8'); ?>">
          <small>https:// দিয়ে শুরু হতে হবে।</small>
        </label>
        <label>নিচের যোগাযোগের লেখা
          <textarea name="contact_text" rows="2" maxlength="300"><?php echo htmlspecialchars($settings['contact_text'], ENT_QUOTES, 'UTF-8'); ?></textarea>
        </label>
        <button type="submit" class="btn btn-small">সংরক্ষণ করুন</button>
      </form>
    </section>

    <section class="card">
      <h2>কমেন্ট / আপডেট (শুধু অ্যাডমিন লিখতে পারে)</h2>
      <p class="regular-note">এখানে লেখা কমেন্ট মূল পাতার "অ্যাডমিনের আপডেট দেখুন" pop-up-এ দেখাবে। ভিজিটররা লিখতে পারে না, শুধু পড়তে পারে।</p>
      <?php if ($edit_comment !== null): ?>
      <form method="post" action="admin.php">
        <input type="hidden" name="form" value="comment_edit">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="comment_id" value="<?php echo (int)$edit_comment['id']; ?>">
        <label>কমেন্ট এডিট করুন
          <textarea name="comment" rows="3" maxlength="500" required><?php echo htmlspecialchars($edit_comment['text'], ENT_QUOTES, 'UTF-8'); ?></textarea>
        </label>
        <button type="submit" class="btn btn-small">আপডেট করুন</button>
        <a class="btn" href="admin.php" style="background:#888;">বাতিল</a>
      </form>
      <?php else: ?>
      <form method="post" action="admin.php">
        <input type="hidden" name="form" value="comment_add">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
        <label>নতুন কমেন্ট লিখুন
          <textarea name="comment" rows="3" maxlength="500" required placeholder="আপডেট বা নোটিশ লিখুন..."></textarea>
        </label>
        <button type="submit" class="btn btn-small">কমেন্ট যোগ করুন</button>
      </form>
      <?php endif; ?>
      <?php if (empty($comments_desc)): ?>
        <p class="empty">এখনো কোনো কমেন্ট নেই।</p>
      <?php else: ?>
        <?php foreach ($comments_desc as $c): ?>
          <div class="comment-item admin-comment">
            <div class="comment-text"><?php echo nl2br(htmlspecialchars($c['text'], ENT_QUOTES, 'UTF-8')); ?></div>
            <div class="comment-date"><?php echo htmlspecialchars($c['created_at'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="comment-actions">
              <a class="btn btn-small" href="admin.php?edit_comment=<?php echo (int)$c['id']; ?>">এডিট</a>
              <form method="post" action="admin.php" class="inline-form" onsubmit="return confirm('এই কমেন্টটি মুছে ফেলবেন?');">
                <input type="hidden" name="form" value="comment_delete">
                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="comment_id" value="<?php echo (int)$c['id']; ?>">
                <button type="submit" class="btn btn-danger btn-small">মুছুন</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

    <?php if ($edit_entry !== null): ?>
    <section class="card">
      <h2>তথ্য এডিট — সিরিয়াল <?php echo bn_digits($edit_entry['serial']); ?></h2>
      <form method="post" action="admin.php">
        <input type="hidden" name="form" value="edit">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="serial" value="<?php echo (int)$edit_entry['serial']; ?>">
        <label>নাম
          <input type="text" name="name" maxlength="100" required value="<?php echo htmlspecialchars($edit_entry['name'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>কলেজের নাম
          <input type="text" name="college" maxlength="150" required value="<?php echo htmlspecialchars($edit_entry['college'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>ডিপার্টমেন্টের নাম
          <input type="text" name="department" maxlength="100" required value="<?php echo htmlspecialchars($edit_entry['department'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>মোবাইল / WhatsApp নম্বর <span class="optional">(ঐচ্ছিক)</span>
          <input type="tel" name="phone" value="<?php echo htmlspecialchars($edit_entry['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>রেজিস্ট্রেশন নাম্বার
          <input type="text" name="reg" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" required value="<?php echo htmlspecialchars($edit_entry['reg'], ENT_QUOTES, 'UTF-8'); ?>">
        </label>
        <label>স্ট্যাটাস
          <select name="status">
            <option value="pending" <?php echo $edit_entry['status'] === 'pending' ? 'selected' : ''; ?>>অপেক্ষায়</option>
            <option value="in_progress" <?php echo $edit_entry['status'] === 'in_progress' ? 'selected' : ''; ?>>কাজ চলছে</option>
            <option value="completed" <?php echo $edit_entry['status'] === 'completed' ? 'selected' : ''; ?>>সম্পন্ন</option>
          </select>
        </label>
        <button type="submit" class="btn">সংরক্ষণ করুন</button>
        <a class="btn" href="admin.php" style="background:#888;">বাতিল</a>
      </form>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2>সব এন্ট্রি (<?php echo bn_digits(count($entries)); ?>টি)</h2>
      <?php if (empty($entries)): ?>
        <p class="empty">এখনো কোনো এন্ট্রি নেই।</p>
      <?php else: ?>
        <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th>সিরিয়াল</th><th>নাম</th><th>কলেজ</th><th>ডিপার্টমেন্ট</th><th>রেজিস্ট্রেশন</th><th>মোবাইল</th><th>WhatsApp</th><th>স্ট্যাটাস</th><th>এডিট</th><th>ট্র্যাশ</th></tr>
          </thead>
          <tbody>
          <?php foreach ($entries as $e): ?>
            <tr>
              <td><?php echo bn_digits($e['serial']); ?></td>
              <td><?php echo htmlspecialchars($e['name'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars($e['college'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars($e['department'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td class="mono"><?php echo htmlspecialchars($e['reg'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td class="mono"><?php echo ($e['phone'] ?? '') !== '' ? htmlspecialchars($e['phone'], ENT_QUOTES, 'UTF-8') : '—'; ?></td>
              <td><?php $wa = wa_number($e['phone'] ?? ''); if ($wa !== ''): ?><a class="btn btn-whatsapp btn-small" href="https://wa.me/<?php echo $wa; ?>?text=<?php echo rawurlencode('আসসালামু আলাইকুম, আপনার মেধা তালিকা প্রস্তুত হয়েছে।'); ?>" target="_blank" rel="noopener">WhatsApp</a><?php else: ?>—<?php endif; ?></td>
              <td>
                <form method="post" action="admin.php" class="inline-form">
                  <input type="hidden" name="form" value="status">
                  <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="serial" value="<?php echo (int)$e['serial']; ?>">
                  <select name="status" onchange="this.form.submit()">
                    <option value="pending" <?php echo $e['status'] === 'pending' ? 'selected' : ''; ?>>অপেক্ষায়</option>
                    <option value="in_progress" <?php echo $e['status'] === 'in_progress' ? 'selected' : ''; ?>>কাজ চলছে</option>
                    <option value="completed" <?php echo $e['status'] === 'completed' ? 'selected' : ''; ?>>সম্পন্ন</option>
                  </select>
                </form>
              </td>
              <td>
                <a class="btn btn-small" href="admin.php?edit=<?php echo (int)$e['serial']; ?>">এডিট</a>
              </td>
              <td>
                <form method="post" action="admin.php" class="inline-form" onsubmit="return confirm('সিরিয়াল <?php echo bn_digits($e['serial']); ?> ট্র্যাশে পাঠাবেন? পাবলিক পেজে আর দেখাবে না, পরে ফিরিয়ে আনা যাবে।');">
                  <input type="hidden" name="form" value="trash">
                  <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="serial" value="<?php echo (int)$e['serial']; ?>">
                  <button type="submit" class="btn btn-danger btn-small">ট্র্যাশে পাঠান</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
      <p><a href="admin.php?logout=1">লগআউট</a></p>
    </section>

    <section class="card">
      <h2>ট্র্যাশ (<?php echo bn_digits(count($trash_entries)); ?>টি)</h2>
      <p class="regular-note">এখানের তথ্য পাবলিক পেজে কেউ দেখে না — শুধু আপনিই দেখতে পাবেন।</p>
      <?php if (empty($trash_entries)): ?>
        <p class="empty">ট্র্যাশ খালি।</p>
      <?php else: ?>
        <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th>সিরিয়াল</th><th>নাম</th><th>কলেজ</th><th>ডিপার্টমেন্ট</th><th>রেজিস্ট্রেশন</th><th>মুছে ফেলার সময়</th><th>ফিরিয়ে আনুন</th><th>স্থায়ীভাবে মুছুন</th></tr>
          </thead>
          <tbody>
          <?php foreach ($trash_entries as $e): ?>
            <tr>
              <td><?php echo bn_digits($e['serial']); ?></td>
              <td><?php echo htmlspecialchars($e['name'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars($e['college'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?php echo htmlspecialchars($e['department'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td class="mono"><?php echo htmlspecialchars($e['reg'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td class="mono"><?php echo htmlspecialchars($e['deleted_at'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
              <td>
                <form method="post" action="admin.php" class="inline-form">
                  <input type="hidden" name="form" value="restore">
                  <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="serial" value="<?php echo (int)$e['serial']; ?>">
                  <button type="submit" class="btn btn-small">ফিরিয়ে আনুন</button>
                </form>
              </td>
              <td>
                <form method="post" action="admin.php" class="inline-form" onsubmit="return confirm('সিরিয়াল <?php echo bn_digits($e['serial']); ?> স্থায়ীভাবে মুছে ফেলবেন? এটা আর ফেরানো যাবে না।');">
                  <input type="hidden" name="form" value="purge">
                  <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                  <input type="hidden" name="serial" value="<?php echo (int)$e['serial']; ?>">
                  <button type="submit" class="btn btn-danger btn-small">স্থায়ীভাবে মুছুন</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <footer class="site-footer">
    <p>মোঃ হাসান মাহমুদ</p>
  </footer>
</div>
</body>
</html>
