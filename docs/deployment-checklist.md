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
