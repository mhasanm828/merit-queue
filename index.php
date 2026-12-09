<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/marquee.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/comments.php';

$message = '';
$message_type = '';
$shown_serial = null;
$already_exists = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $college = trim($_POST['college'] ?? '');
    $dept  = trim($_POST['department'] ?? '');
    $reg   = trim($_POST['reg'] ?? '');
    $phone = normalize_phone($_POST['phone'] ?? '');
    $support = isset($_POST['support']) && $_POST['support'] === '1';

    $errors = [];
    if ($name === '') $errors[] = 'নাম লিখুন।';
    elseif (mb_strlen($name, 'UTF-8') > MAX_NAME_LEN) $errors[] = 'নাম অনেক বড়।';
    if ($college === '') $errors[] = 'কলেজের নাম লিখুন।';
    elseif (mb_strlen($college, 'UTF-8') > MAX_COLLEGE_LEN) $errors[] = 'কলেজের নাম অনেক বড়।';
    if ($dept === '') $errors[] = 'ডিপার্টমেন্টের নাম লিখুন।';
    elseif (mb_strlen($dept, 'UTF-8') > MAX_DEPT_LEN) $errors[] = 'ডিপার্টমেন্টের নাম অনেক বড়।';
    if (!preg_match('/^[0-9]{11}$/', $reg)) $errors[] = 'রেজিস্ট্রেশন নাম্বার ১১ সংখ্যার হতে হবে (শুধু সংখ্যা)।';
    if (!valid_phone($phone)) $errors[] = 'মোবাইল নম্বরটি সঠিক নয় (১০–১৫ সংখ্যা)।';

    if ($errors) {
        $message = implode(' ', $errors);
        $message_type = 'error';
    } else {
        // Duplicate check + insert, under one lock.
        $found_serial = null;
        $new_serial = null;
        update_requests(function (&$data) use ($name, $college, $dept, $reg, $phone, $support, &$found_serial, &$new_serial) {
            foreach ($data as &$e) {
                if (($e['reg'] ?? '') === $reg) {
                    $found_serial = (int)$e['serial'];
                    if ($support && empty($e['support'])) {
                        $e['support'] = true;
                        return true; // save the supporter flag
                    }
                    return false; // do not save
                }
            }
            unset($e);
            $max = 0;
            foreach ($data as $e) $max = max($max, (int)($e['serial'] ?? 0));
            $new_serial = $max + 1;
            $data[] = [
                'serial'     => $new_serial,
                'name'       => $name,
                'college'    => $college,
                'department' => $dept,
                'reg'        => $reg,
                'phone'      => $phone,
                'support'    => $support,
                'status'     => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
            ];
            return true;
        });
        if ($found_serial !== null) {
            $shown_serial = $found_serial;
            $already_exists = true;
            $message = 'এই রেজিস্ট্রেশন নাম্বারটি আগেই জমা দেওয়া হয়েছে।';
            $message_type = 'info';
        } elseif ($new_serial !== null) {
            $shown_serial = $new_serial;
            $message = 'আপনার অনুরোধটি জমা হয়েছে।';
            $message_type = 'success';
        } else {
            $message = 'দুঃখিত, জমা দেওয়া যায়নি। আবার চেষ্টা করুন।';
            $message_type = 'error';
        }

        // Telegram alerts (silent if not configured in config.php).
        if ($new_serial !== null) {
            $tg = 'নতুন অনুরোধ — সিরিয়াল ' . $new_serial
                . "\nনাম: $name\nকলেজ: $college\nডিপার্টমেন্ট: $dept\nরেজি: $reg"
                . ($phone !== '' ? "\nমোবাইল: $phone" : '');
            tg_send($tg);
        }
        if ($support && ($new_serial !== null || $found_serial !== null)) {
            $s_serial = $new_serial ?? $found_serial;
            $tg2 = '⭐ সাপোর্টার — সিরিয়াল ' . $s_serial
                . "\nনাম: $name\nকলেজ: $college\nডিপার্টমেন্ট: $dept\nরেজি: $reg"
                . ($phone !== '' ? "\nমোবাইল: $phone" : '');
            tg_send($tg2);
        }
    }
}

$entries = load_requests();
$stats = count_stats($entries);
// Newest first for the public list.
$entries_desc = array_reverse($entries);
// Admin-managed settings + admin-only comments (public page only reads them).
$settings = load_settings();
$comments_desc = array_reverse(load_comments());
$wa_link = admin_whatsapp_link();
$wa_display = settings_display_number();
// Time estimates: 1 unfinished item = 1 hour, counted in serial order.
// Supporters always show 30 minutes; completed items show nothing.
$unfinished_pos = 0;
$estimates = [];
foreach ($entries as $e) {
    if (($e['status'] ?? 'pending') === 'completed') continue;
    $unfinished_pos++;
    if (!empty($e['support'])) {
        $estimates[(int)$e['serial']] = 'আনুমানিক ৩০ মিনিট';
    } else {
        $estimates[(int)$e['serial']] = 'আনুমানিক ' . bn_digits($unfinished_pos) . ' ঘণ্টা';
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>মেধা তালিকা অনুরোধ — অনার্স ১ম বর্ষ (২০২৫)</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">

  <header class="site-header">
    <div class="eyebrow">জাতীয় বিশ্ববিদ্যালয়</div>
    <h1>অনার্স ১ম বর্ষ (২০২৫) — মেধা তালিকা অনুরোধ</h1>
    <p class="subtitle">কলেজ ও ডিপার্টমেন্টের পুরো মেধা তালিকা পেতে নিচের ফরমটি পূরণ করুন।</p>
  </header>

  <?php $marquee_text = load_marquee(); if ($marquee_text !== ''): ?>
  <div class="marquee-bar" aria-label="ঘোষণা"><div class="marquee-track"><span><?php echo htmlspecialchars($marquee_text, ENT_QUOTES, 'UTF-8'); ?></span><span aria-hidden="true"><?php echo htmlspecialchars($marquee_text, ENT_QUOTES, 'UTF-8'); ?></span></div></div>
  <?php endif; ?>

  <!-- Live stats -->
  <section class="stats" aria-label="লাইভ পরিসংখ্যান">
    <div class="stat"><span class="stat-num" id="stat-total"><?php echo bn_digits($stats['total']); ?></span><span class="stat-label">মোট এন্ট্রি</span></div>
    <div class="stat"><span class="stat-num" id="stat-completed"><?php echo bn_digits($stats['completed']); ?></span><span class="stat-label">সম্পন্ন</span></div>
    <div class="stat"><span class="stat-num" id="stat-in_progress"><?php echo bn_digits($stats['in_progress']); ?></span><span class="stat-label">কাজ চলছে</span></div>
    <div class="stat"><span class="stat-num" id="stat-pending"><?php echo bn_digits($stats['pending']); ?></span><span class="stat-label">অপেক্ষায়</span></div>
  </section>
  <p class="live-note">পরিসংখ্যান প্রতি ৩০ সেকেন্ডে স্বয়ংক্রিয়ভাবে হালনাগাদ হয়।</p>
  <p class="howto-link-wrap"><button type="button" class="howto-link" id="open-howto">❓ কিভাবে কাজ করে?</button></p>

  <!-- Admin updates (pop-up, read-only for visitors) -->
  <button type="button" class="btn btn-updates" id="open-comments">📢 অ্যাডমিনের আপডেট দেখুন<?php if (!empty($comments_desc)): ?> (<?php echo bn_digits(count($comments_desc)); ?>)<?php endif; ?></button>

  <?php if ($message !== ''): ?>
    <div class="notice notice-<?php echo htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8'); ?>">
      <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
      <?php if ($shown_serial !== null): ?>
        <div class="serial-big">আপনার সিরিয়াল নাম্বার: <strong><?php echo bn_digits($shown_serial); ?></strong></div>
        <?php if ($already_exists): ?>
          <div class="serial-note">নতুন এন্ট্রি তৈরি হয়নি — আগের সিরিয়ালটিই দেখানো হয়েছে।</div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- Request form -->
  <section class="card">
    <h2>অনুরোধের ফরম</h2>
    <p class="regular-note">শুধুমাত্র <strong>রেগুলার</strong> শিক্ষার্থীদের জন্য — ইরেগুলার / ইম্প্রুভমেন্ট নয়।</p>
    <form method="post" action="index.php" autocomplete="off">
      <label>নাম
        <input type="text" name="name" required maxlength="100" placeholder="আপনার নাম"
               value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
      </label>
      <label>কলেজের নাম
        <input type="text" name="college" required maxlength="150" placeholder="যেমন: সরকারি ব্রজমোহন কলেজ"
               value="<?php echo htmlspecialchars($_POST['college'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
      </label>
      <label>ডিপার্টমেন্টের নাম
        <input type="text" name="department" required maxlength="100" placeholder="যেমন: মার্কেটিং"
               value="<?php echo htmlspecialchars($_POST['department'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
      </label>
      <label>মোবাইল / WhatsApp নম্বর <span class="optional">(ঐচ্ছিক)</span>
        <input type="tel" name="phone" maxlength="20" placeholder="যেমন: 01XXXXXXXXX">
        <small>ভবিষ্যতে আপডেট দেওয়ার জন্য আপনার সাথে যোগাযোগ করা হবে।</small>
      </label>
      <label>রেজিস্ট্রেশন নাম্বার
        <input type="text" name="reg" required inputmode="numeric" pattern="[0-9]{11}" maxlength="11" minlength="11"
               placeholder="১১ সংখ্যার রেজিস্ট্রেশন নাম্বার">
        <small>শুধু সংখ্যা, ঠিক ১১টি।</small>
      </label>
      <label class="check-label"><input type="checkbox" name="support" value="1"> আমি সাপোর্ট করে আগে পেতে চাই</label>
      <button type="submit" class="btn">জমা দিন</button>
    </form>
  </section>

  <!-- Support / priority -->
  <section class="card support-card">
    <h2>তাড়াতাড়ি করাতে চান?</h2>
    <p>সিরিয়াল ভেঙে আপনার কাজটি আগে করাতে চাইলে সাপোর্ট করুন — সাপোর্টকারীদের কাজ অগ্রাধিকার পায়।</p>
    <div class="support-buttons">
      <a class="btn btn-gold btn-support" href="<?php echo htmlspecialchars(SUPPORT_URL, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">⭐ ৩০ মিনিটের ভিতর পেতে সাপোর্ট করুন</a>
      <a class="btn btn-video" href="how-to-support.mp4" target="_blank" rel="noopener">▶ কিভাবে করবেন — ভিডিও দেখুন</a>
    </div>
  </section>

  <!-- Public queue -->
  <section class="card">
    <h2>সারি (লাইভ)</h2>
    <?php if (empty($entries_desc)): ?>
      <p class="empty">এখনো কোনো অনুরোধ জমা পড়েনি।</p>
    <?php else: ?>
      <div id="queue-list">
        <?php foreach ($entries_desc as $e): ?>
          <div class="queue-item">
            <span class="q-serial"><?php echo bn_digits($e['serial']); ?></span>
            <div class="q-main">
              <div class="q-name"><?php echo htmlspecialchars($e['name'], ENT_QUOTES, 'UTF-8'); ?></div>
              <div class="q-meta"><?php echo htmlspecialchars($e['college'], ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($e['department'], ENT_QUOTES, 'UTF-8'); ?></div>
              <div class="q-reg">রেজি: <?php echo htmlspecialchars(mask_reg($e['reg']), ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div class="q-side">
              <span class="badge badge-<?php echo htmlspecialchars($e['status'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(status_label($e['status']), ENT_QUOTES, 'UTF-8'); ?></span>
              <?php if (isset($estimates[(int)$e['serial']])): ?>
                <span class="q-time"><?php echo htmlspecialchars($estimates[(int)$e['serial']], ENT_QUOTES, 'UTF-8'); ?></span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Contact admin (WhatsApp message only, no call) -->
  <section class="card contact-card">
    <h2>অ্যাডমিনের সাথে যোগাযোগ</h2>
    <p><?php echo htmlspecialchars($settings['contact_text'], ENT_QUOTES, 'UTF-8'); ?></p>
    <div class="contact-rows">
      <div class="contact-row">
        <span class="contact-label">📘 ফেসবুক পেজ:</span>
        <a href="<?php echo htmlspecialchars($settings['facebook_page_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($settings['facebook_page_name'], ENT_QUOTES, 'UTF-8'); ?></a>
      </div>
      <div class="contact-row">
        <span class="contact-label">💬 WhatsApp নম্বর:</span>
        <span class="contact-number"><?php echo htmlspecialchars($wa_display, ENT_QUOTES, 'UTF-8'); ?></span>
      </div>
    </div>
    <?php if ($wa_link !== ''): ?>
      <a class="btn btn-whatsapp btn-contact" href="<?php echo htmlspecialchars($wa_link, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">💬 <?php echo htmlspecialchars($settings['whatsapp_button_text'], ENT_QUOTES, 'UTF-8'); ?></a>
      <p class="contact-note">শুধু মেসেজ — কল নয়।</p>
    <?php endif; ?>
  </section>

  <footer class="site-footer">
    <p>মোঃ হাসান মাহমুদ &bull; ফ্রি সেবা — ধৈর্য ধরে অপেক্ষা করুন।</p>
  </footer>
</div>

<!-- Comments pop-up (admin writes, visitors only read) -->
<div class="modal-backdrop" id="comments-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="comments-title">
    <div class="modal-head">
      <h2 id="comments-title">📢 অ্যাডমিনের আপডেট</h2>
      <button type="button" class="modal-close" id="close-comments" aria-label="বন্ধ করুন">✕</button>
    </div>
    <div class="modal-body">
      <?php if (empty($comments_desc)): ?>
        <p class="empty">এখনো কোনো আপডেট দেওয়া হয়নি।</p>
      <?php else: ?>
        <?php foreach ($comments_desc as $c): ?>
          <div class="comment-item">
            <div class="comment-text"><?php echo nl2br(htmlspecialchars($c['text'], ENT_QUOTES, 'UTF-8')); ?></div>
            <div class="comment-date"><?php echo htmlspecialchars($c['created_at'], ENT_QUOTES, 'UTF-8'); ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- How it works (shown once per day; reopen anytime with the link above) -->
<div class="modal-backdrop" id="howto-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="howto-title">
    <div class="modal-head">
      <h2 id="howto-title">❓ কিভাবে কাজ করে?</h2>
      <button type="button" class="modal-close" id="close-howto" aria-label="বন্ধ করুন">✕</button>
    </div>
    <div class="modal-body">
      <ol class="howto-steps">
        <li>ফরম পূরণ করুন — নাম, কলেজ, ডিপার্টমেন্ট, রেজিস্ট্রেশন নম্বর।</li>
        <li>জমা দিলে আপনার সিরিয়াল নম্বর পাবেন।</li>
        <li>সারিতে আপনার অবস্থান ও আনুমানিক সময় দেখুন — ১টা = ১ ঘণ্টা।</li>
        <li>সাপোর্ট করলে ৩০ মিনিটের ভিতরে PDF পাবেন।</li>
        <li>অ্যাডমিনের আপডেট/কমেন্ট দেখুন।</li>
        <li>প্রয়োজনে নিচের WhatsApp লিংকে মেসেজ করুন।</li>
      </ol>
      <button type="button" class="btn btn-gold howto-ok" id="howto-ok">বুঝেছি</button>
    </div>
  </div>
</div>

<script>
// Admin-updates pop-up (read-only for visitors).
function openComments(){ document.getElementById('comments-modal').hidden = false; document.body.style.overflow = 'hidden'; }
function closeComments(){ document.getElementById('comments-modal').hidden = true; document.body.style.overflow = ''; }
document.getElementById('open-comments').addEventListener('click', openComments);
document.getElementById('close-comments').addEventListener('click', closeComments);
document.getElementById('comments-modal').addEventListener('click', function(e){ if (e.target === this) closeComments(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeComments(); });

// How-it-works pop-up: once per day per visitor (localStorage date check).
var HOWTO_KEY = 'mq-howto-date';
function todayStr(){ var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
function openHowto(){ document.getElementById('howto-modal').hidden = false; document.body.style.overflow = 'hidden'; }
function closeHowto(){ document.getElementById('howto-modal').hidden = true; document.body.style.overflow = ''; }
document.getElementById('open-howto').addEventListener('click', openHowto);
document.getElementById('close-howto').addEventListener('click', closeHowto);
document.getElementById('howto-ok').addEventListener('click', closeHowto);
document.getElementById('howto-modal').addEventListener('click', function(e){ if (e.target === this) closeHowto(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeHowto(); });
try {
  if (localStorage.getItem(HOWTO_KEY) !== todayStr()) {
    openHowto();
    localStorage.setItem(HOWTO_KEY, todayStr());
  }
} catch (err) { /* private mode: skip the auto pop-up, manual button still works */ }

function bn(n){ return String(n).replace(/[0-9]/g, function(d){ return '০১২৩৪৫৬৭৮৯'[d]; }); }
function esc(s){ return String(s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }

function refreshStats(){
  fetch('stats.php', {cache: 'no-store'})
    .then(function(r){ return r.json(); })
    .then(function(s){
      document.getElementById('stat-total').textContent = bn(s.total);
      document.getElementById('stat-completed').textContent = bn(s.completed);
      document.getElementById('stat-in_progress').textContent = bn(s.in_progress);
      document.getElementById('stat-pending').textContent = bn(s.pending);
    })
    .catch(function(){ /* keep last values on error */ });
}

function refreshQueue(){
  fetch('queue.php', {cache: 'no-store'})
    .then(function(r){ return r.json(); })
    .then(function(d){
      var list = document.getElementById('queue-list');
      if (!list) return;
      var html = '';
      var entries = d.entries.slice().reverse(); // newest first
      // Time estimates: 1 unfinished item = 1 hour, counted in serial order.
      // Supporters always show 30 minutes; completed items show nothing.
      var pos = 0;
      var est = {};
      d.entries.forEach(function(e){
        if (e.status === 'completed') return;
        pos++;
        est[e.serial] = e.support ? 'আনুমানিক ৩০ মিনিট' : 'আনুমানিক ' + bn(pos) + ' ঘণ্টা';
      });
      entries.forEach(function(e){
        html += '<div class="queue-item">'
          + '<span class="q-serial">' + bn(e.serial) + '</span>'
          + '<div class="q-main">'
          + '<div class="q-name">' + esc(e.name) + '</div>'
          + '<div class="q-meta">' + esc(e.college) + ' &bull; ' + esc(e.department) + '</div>'
          + '<div class="q-reg">রেজি: ' + esc(e.reg_masked) + '</div>'
          + '</div>'
          + '<div class="q-side">'
          + '<span class="badge badge-' + esc(e.status) + '">' + esc(e.status_label) + '</span>'
          + (est[e.serial] ? '<span class="q-time">' + esc(est[e.serial]) + '</span>' : '')
          + '</div>'
          + '</div>';
      });
      list.innerHTML = html || '<p class="empty">এখনো কোনো অনুরোধ জমা পড়েনি।</p>';
    })
    .catch(function(){});
}

setInterval(function(){ refreshStats(); refreshQueue(); }, 30000);
</script>
</body>
</html>
