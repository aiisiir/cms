<?php

return [
    /*
     | Timezone used to turn stored UTC dates into the calendar day shown on the site
     | (record dates, Jalali conversion). Storage itself is always UTC (APP_TIMEZONE).
     */
    'display_timezone' => env('CMS_DISPLAY_TIMEZONE', 'Asia/Tehran'),

    /*
     | Media library. Files live on a PRIVATE disk and are served through /media/{id} (never executed, never
     | listed). max_kb: upload size limit. max_pixels: refuses decompression bombs.
     */
    'media' => [
        'disk' => env('CMS_MEDIA_DISK', 'local'),
        'max_kb' => (int) env('CMS_MEDIA_MAX_KB', 10240),
        'max_pixels' => 40_000_000,
        'max_width' => 2400,
    ],
];
