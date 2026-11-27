# CMS (v0.0.2)

پنل مدیریت محتوای مستقل از نوع محتوا و ظاهر. Laravel 13 + MariaDB. مستقل از پروژه‌ی نمایشگاه (`iran-build-expo` = v0.0.1).

## وضعیت
M1 (هسته‌ی داده): سایت/زبان، کاربر و نقش و مجوز، Audit، صفحه (درختی)، مجموعه و رکورد، دسته‌بندی درختی، کلمه‌ی کلیدی، تاریخچه‌ی نسخه، گروه ترجمه (hreflang دستی). هنوز رابط کاربری ندارد؛ رابط پنل در M4 است.

برنامه: `docs/milestones.md`. استقرار: `docs/deployment-checklist.md`.

## اجرا
```
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan test
```
