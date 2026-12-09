# মেধা তালিকা অনুরোধ — Merit Queue App

Honours 1st Year (2025) merit-list request queue. Plain PHP, JSON file storage —
no database, no framework, no composer.

- Public page (`index.php`): request form (Regular students only), live stats,
  live queue with masked registration numbers, admin updates pop-up, SupportKori
  button, how-to video, WhatsApp contact (message only, no call).
- Admin panel (`admin.php`): password login, status change, edit entries,
  trash / restore / permanent delete, marquee text, site settings (WhatsApp
  button + contact text), admin-only comments.
- Time estimates in the queue: 1 unfinished item = 1 hour, counted in serial
  order; supporters always show ~30 minutes; completed items show no estimate.

## Setup

1. Copy `config.sample.php` to `config.php` and set `ADMIN_PASSWORD`.
   (Never commit `config.php` — it is git-ignored.)
2. Optional: fill in `TELEGRAM_BOT_TOKEN` and `TELEGRAM_CHAT_ID` in `config.php`
   for new-request and supporter alerts. Leave both empty to disable.
3. Make `data/` writable by the web server (`chmod 775 data` or similar).
4. Upload everything to your PHP host (e.g. `public_html/merit-queue/`).

## Files

| File | What it does |
| --- | --- |
| `index.php` | Public page + request form + live queue |
| `admin.php` | Admin panel (login, entries, trash, settings, comments) |
| `config.php` | Password, Telegram, helpers (not in git — see `config.sample.php`) |
| `style.css` | Navy `#0F2949` + gold `#D4AF37`, Anek Bangla, mobile-first |
| `queue.php` / `stats.php` | JSON endpoints for the 30-second live refresh |
| `marquee.php` | Marquee text helpers (`data/marquee.json`) |
| `settings.php` | Site settings helpers (`data/settings.json`) |
| `comments.php` | Admin-only comments helpers (`data/comments.json`) |
| `trash.php` | Trash helpers (`data/trash.json`) |
| `data/` | JSON storage. `requests.json` / `trash.json` hold user data and are not committed. |
| `how-to-support.mp4` | SupportKori how-to video |

## Notes

- Registration numbers are shown masked on the public page (`2421******324`).
  Phone numbers never appear publicly.
- Support link: https://www.supportkori.com/mhasanm828
