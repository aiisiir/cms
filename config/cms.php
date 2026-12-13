<?php

return [
    /*
     | Timezone used to turn stored UTC dates into the calendar day shown on the site
     | (record dates, Jalali conversion). Storage itself is always UTC (APP_TIMEZONE).
     */
    // While the site is being built, a module without its own view shows the parameters view (every variable and the data).
    // Set CMS_INSPECT_DEFAULT=false at launch so such modules use their type's normal markup again.
    'inspect_default' => env('CMS_INSPECT_DEFAULT', true),
    'display_timezone' => env('CMS_DISPLAY_TIMEZONE', 'Asia/Tehran'),

    /*
     | Text and background colours the rich-text editor offers. CSP forbids inline styles, so the sanitiser turns a colour
     | into the class c-<hex> / bg-<hex> and drops any other colour. Every colour needs its rule in public/content.css
     | and its entry in public/admin/editor.js (a test keeps the three in step).
     */
    'editor_colors' => ['1f2937', 'dc2626', 'ea580c', 'ca8a04', '16a34a', '0891b2', '2563eb', '7c3aed', 'db2777', '6b7280', 'ffffff'],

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
