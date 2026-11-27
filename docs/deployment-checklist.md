# چک‌لیست استقرار (به‌تدریج کامل می‌شود)

هر مرحله موارد خودش را اضافه می‌کند. نسخه‌ی نهایی در پایان ۰٫۰٫۲ تحویل می‌شود.

## M1
- [ ] دیتابیس MariaDB با `utf8mb4_unicode_ci` ساخته شده.
- [ ] `.env` از `.env.example`: `APP_ENV=production`، `APP_DEBUG=false`، `APP_URL` با https، `APP_KEY` تولیدشده.
- [ ] `SESSION_DRIVER=database` (لیست نشست‌های فعال و Kill Session).
- [ ] هاست بدون SSH: `php artisan migrate --force` را نمی‌توان زد؛ SQL خروجی migration را از طریق phpMyAdmin اجرا کنید (روش دقیق در M7 مستند می‌شود).
- [ ] `ADMIN_EMAIL` و `ADMIN_PASSWORD` برای اولین سوپرادمین؛ بعد از ورود رمز را عوض کنید و `ADMIN_PASSWORD` را از `.env` پاک کنید.
- [ ] پس از هر استقرار: پاک‌کردن کش (`bootstrap/cache/*.php`، `storage/framework/views`).
