<?php

return [
    /*
     | Timezone used to turn stored UTC dates into the calendar day shown on the site
     | (record dates, Jalali conversion). Storage itself is always UTC (APP_TIMEZONE).
     */
    'display_timezone' => env('CMS_DISPLAY_TIMEZONE', 'Asia/Tehran'),

    // Days a deleted page / record / module stays in the trash (restorable) before it and its history are purged.
    'trash_days' => (int) env('CMS_TRASH_DAYS', 30),

    /*
     | Media library. Files live on a PRIVATE disk by default and are served through /media/{id} (never executed, never
     | listed). max_kb: upload size limit. max_pixels: refuses decompression bombs.
     | shortcut: limits and allowed types are code/env for now; making them editable by the super admin is planned for 0.0.3.
     */
    'media' => [
        'disk' => env('CMS_MEDIA_DISK', 'local'),
        // controller = every file goes through /media/{id} (works with a private disk).
        // file = url is the file's own address (needs CMS_MEDIA_DISK=public and `php artisan storage:link`).
        'delivery' => env('CMS_MEDIA_DELIVERY', 'controller'),
        'max_kb' => (int) env('CMS_MEDIA_MAX_KB', 10240),
        'max_pixels' => 40_000_000,
        'max_width' => 2400,
    ],
];
