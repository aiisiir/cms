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
- `CMS_TRASH_DAYS` (default 30): how long deleted pages/records/modules stay restorable.
- The host must run `php artisan schedule:run` every minute (cron); it runs `cms:purge-trash` daily at 03:30 (deletes expired items with their history).

## PHP ini (uploads)
- `upload_max_filesize` and `post_max_size` must be at least `CMS_MEDIA_MAX_KB` (post_max_size a bit larger); `max_file_uploads` ≥ files per drag-and-drop batch; `memory_limit` must fit the largest image (`max_pixels` × ~5 bytes) while resizing.
- `CMS_MEDIA_DISK`, `CMS_MEDIA_DELIVERY` (`controller|file`; `file` needs `php artisan storage:link`).

## Rich-text editor (Jodit)
- Run once locally (needs Node): `npm install && npm run editor:install` (`scripts/install-editor.mjs`). It copies the newest Jodit 4.x (MIT) build into `public/admin/vendor/jodit/`; commit that folder. Without it the editor does not load and the field stays a plain textarea. The CSP needs no change (same-origin files).

## Release for a no-SSH host (Liara)
- Local `.env` (`APP_ENV=local`): `php artisan migrate:fresh --seed`, then export the database as SQL. Import it on the host (phpMyAdmin).
- `composer install --no-dev --optimize-autoloader`, then `php scripts/build-release.php` → `release.zip` (`app/` = project, `public_html/` = `public/`; no `.env`, tests, docs, uploads or bundles).
- On the host: upload, extract, create `app/.env` from `.env.production.example`, make `storage/` and `bootstrap/cache` writable.
- Afterwards run `composer install` locally with dev packages again before testing.

- `storage/app/bundles` must be writable (css/js bundles of the pages are written there; old ones are pruned by `cms:purge-trash`). Serve `/assets/*` with gzip/brotli at the host.

## هنگام استقرار ۰.۰.۲ از مالک بپرس و با هم تکمیل کن
- سنجش Lighthouse / Core Web Vitals (مالک می‌سنجد، نتیجه را می‌دهد؛ کنار گذاشته نشود)
- دیدن پنل در مرورگر واقعی (nonce/CSP، ادیتور، آیتم‌های سربرگ، drag&drop)
- گذاشتن فایل‌های Jodit و تست ادیتور
- `migrate:fresh --seed` روی MariaDB واقعی
- تست پاک‌سازی bundle: در لیارا از «برنامه ← کنسول ← اتصال» (bash) اجرا شود:
  `touch -d '100 days ago' storage/app/bundles/<یک فایل>` سپس `php artisan cms:purge-trash`؛ فایل باید پاک و با بازکردن صفحه دوباره ساخته شود
- cron برای `schedule:run` (زباله‌دان و پاک‌سازی bundle)
