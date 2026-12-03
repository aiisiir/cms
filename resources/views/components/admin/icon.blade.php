{{--
    One Lucide icon (ISC licence) from the self-hosted sprite public/admin/vendor/lucide/sprite.svg (put there by `npm run editor:install`).

    Props   : name = a Lucide icon name (https://lucide.dev/icons). Purely decorative: the text next to it says what it is,
              so a missing sprite only costs the picture. Used by: admin layout, toolbars, list rows, context menus.
--}}
@props(['name'])
<svg class="adm-ico" aria-hidden="true" focusable="false"><use href="/admin/vendor/lucide/sprite.svg#{{ $name }}"/></svg>
