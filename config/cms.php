<?php

return [
    /*
     | Timezone used to turn stored UTC dates into the calendar day shown on the site
     | (record dates, Jalali conversion). Storage itself is always UTC (APP_TIMEZONE).
     */
    'display_timezone' => env('CMS_DISPLAY_TIMEZONE', 'Asia/Tehran'),
];
