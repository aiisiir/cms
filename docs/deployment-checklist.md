# چک‌لیست استقرار (به‌تدریج کامل می‌شود)

هر مرحله موارد خودش را اضافه می‌کند. نسخه‌ی نهایی در پایان ۰٫۰٫۲ تحویل می‌شود.

## M1
- [ ] دیتابیس MariaDB با `utf8mb4_unicode_ci` ساخته شده.
- [ ] `.env` از `.env.example`: `APP_ENV=production`، `APP_DEBUG=false`، `APP_URL` با https، `APP_KEY` تولیدشده.
- [ ] `SESSION_DRIVER=database` (لیست نشست‌های فعال و Kill Session).
- [ ] هاست بدون SSH: `php artisan migrate --force` را نمی‌توان زد؛ SQL خروجی migration را از طریق phpMyAdmin اجرا کنید (روش دقیق در M7 مستند می‌شود).
- [ ] `ADMIN_EMAIL` و `ADMIN_PASSWORD` برای اولین سوپرادمین؛ بعد از ورود رمز را عوض کنید و `ADMIN_PASSWORD` را از `.env` پاک کنید.
- [ ] پس از هر استقرار: پاک‌کردن کش (`bootstrap/cache/*.php`، `storage/framework/views`).

## M2
- [ ] `APP_TIMEZONE=UTC` (ذخیره‌ی تاریخ‌ها) و `CMS_DISPLAY_TIMEZONE=Asia/Tehran` (روزی که در سایت نمایش داده می‌شود).
- [ ] پوشه‌ی `storage/framework/mustache` قابل نوشتن باشد (کش کامپایل نماها؛ بدون آن سایت کند می‌شود ولی کار می‌کند).
- [ ] `composer install` باید `mustache/mustache` را نصب کند (در `vendor/` همراه release باشد).
- [ ] صفحه‌ی اصلی هر زبان = صفحه‌ای با slug برابر `home` در همان زبان و وضعیت Published؛ بدون آن `/fa` خطای 404 می‌دهد.
- [ ] هدر CSP فقط inline با nonce را اجازه می‌دهد؛ اسکریپت خارجی قالب باید از طریق «لینک خارجی قالب» بیاید (nonce می‌گیرد)، نه دستی داخل head بدون `<script>` استاندارد.
- [ ] بعد از seed: نماهای آماده (`preset-*`) ساخته شده‌اند.

## Trash (زباله‌دان) and scheduler
- `CMS_TRASH_DAYS` (default 30): how long deleted pages, records, modules, media, templates (with their theme folder), views and categories stay restorable.
- The host must run `php artisan schedule:run` every minute (cron); it runs `cms:purge-trash` daily at 03:30 (deletes expired items with their history).

## Template zips (theme folders)
- PHP extension `zip` must be on (the settings screen warns when it is not). `public/theme/` must be writable by PHP and is **not** in git (only `public/theme/.htaccess` is): do not let a deploy delete it, and include it in backups.
- `public/theme/.htaccess` (no script execution, no listing, nosniff, a CSP on svg) needs the same Apache overrides the root `.htaccess` already uses; verify once by opening `/theme/anything.php` (must be 403/404) after putting a harmless file there.
- Limits are edited in the panel (site settings); PHP's `upload_max_filesize` / `post_max_size` still cap a single upload.

## PHP ini (uploads)
- `upload_max_filesize` and `post_max_size` must be at least `CMS_MEDIA_MAX_KB` (post_max_size a bit larger); `max_file_uploads` ≥ files per drag-and-drop batch; `memory_limit` must fit the largest image (`max_pixels` × ~5 bytes) while resizing.
- `CMS_MEDIA_DISK`, `CMS_MEDIA_DELIVERY` (`controller|file`; `file` needs `php artisan storage:link`).

## Icons (Lucide)
- Same step as Jodit: `npm install && npm run editor:install` copies `sprite.svg` into `public/admin/vendor/lucide/` (ISC licence); commit that folder. Without it the panel works, just without pictures.

## Rich-text editor (Jodit)
- Run once locally (needs Node): `npm install && npm run editor:install` (`scripts/install-editor.mjs`). It copies the newest Jodit 4.x (MIT) build into `public/admin/vendor/jodit/`; commit that folder. Without it the editor does not load and the field stays a plain textarea. The CSP needs no change (same-origin files).

## Release for a no-SSH host (Liara)
- Local `.env` (`APP_ENV=local`): `php artisan migrate:fresh --seed`, then export the database as SQL. Import it on the host (phpMyAdmin).
- `composer install --no-dev --optimize-autoloader`, then `php scripts/build-release.php` → `release.zip` (`app/` = project, `public_html/` = `public/`; no `.env`, tests, docs, uploads or bundles).
- On the host: upload, extract, create `app/.env` from `.env.production.example`, make `storage/` and `bootstrap/cache` writable.
- Afterwards run `composer install` locally with dev packages again before testing.

- `storage/app/bundles` must be writable (css/js bundles of the pages are written there; old ones are pruned by `cms:purge-trash`). Serve `/assets/*` with gzip/brotli at the host.

## Editor colours, sizes and fonts
The sanitiser turns the editor's styles into classes (`c-<hex>`, `bg-<hex>`, `fs-<px>`, `ff-<name>`, `ta-<align>`). Link `public/content.css` from the template's head items, or the colours do not show on the site.

## Error-log times
Rows logged before this version carry the database server's local time, so they show 3:30 too late; new rows are correct.

## Script policy columns (added 2026-12-20, no rebuild needed)
Existing database: run once in phpMyAdmin (new databases get them from the migrations):
```sql
ALTER TABLE templates ADD COLUMN inline_events TINYINT(1) NOT NULL DEFAULT 0 AFTER js_enabled;
ALTER TABLE sites ADD COLUMN script_hosts VARCHAR(600) NULL AFTER theme_traversal;
```

## Site fonts column (added 2026-12-26, no rebuild needed)
```sql
ALTER TABLE sites ADD COLUMN fonts JSON NULL AFTER script_hosts;
ALTER TABLE templates ADD COLUMN fonts JSON NULL AFTER inline_events;
ALTER TABLE pages ADD COLUMN fonts JSON NULL AFTER head_items;
```
`public/fonts/` must be writable and kept by deploys (fonts uploaded in the panel live there; it is git-ignored).
