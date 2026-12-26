<?php

namespace App\Admin;

use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Gate;

/**
 * The panel's main menu: top-level links and groups with their links, already filtered by the signed-in user's permissions.
 * Used by resources/views/admin/layout.blade.php only. Each entry: label, icon, and either url+routes (a link) or items (a group).
 * `routes` are route-name patterns (request()->routeIs) that mark the entry as the current one.
 */
final class Navigation
{
    /** @return list<array<string, mixed>> */
    public static function menu(): array
    {
        $contentTypes = array_map(fn ($t) => ['label' => $t->label, 'icon' => $t->icon, 'url' => route('admin.records', $t->key), 'type' => $t->key, 'routes' => ['admin.records*']], ModuleRegistry::all());

        $menu = [
            ['label' => 'پیشخوان', 'icon' => 'layout-dashboard', 'url' => route('admin.dashboard'), 'routes' => ['admin.dashboard']],
            Gate::allows('pages.manage') ? ['label' => 'صفحه‌ها', 'icon' => 'file-text', 'pages' => \App\Models\Page::flatTree(), 'current' => request()->routeIs('admin.pages*')] : null, // the page tree lives in the menu
            self::group('محتوا', 'folder', Gate::allows('records.manage') ? $contentTypes : []),
            self::link('media.manage', 'رسانه', 'image', 'admin.media', ['admin.media*']),
            self::group('مدیریت ساختار', 'layers', [
                self::link('modules.manage', 'ماژول‌ها', 'package', 'admin.modules', ['admin.modules*']),
                self::link('categories.manage', 'دسته‌ها', 'tag', 'admin.categories', ['admin.categories*']),
            ]),
            self::group('ظاهر نمایشی', 'palette', [
                self::link('templates.manage', 'قالب‌ها', 'layout-template', 'admin.templates', ['admin.templates*']),
                self::link('views.manage', 'نماها', 'eye', 'admin.views', ['admin.views*']),
            ]),
            self::group('مدیریت کاربران', 'users', [
                self::link('users.manage', 'کاربران', 'user', 'admin.users', ['admin.users*']),
                self::link('roles.manage', 'نقش‌ها', 'shield-check', 'admin.roles', ['admin.roles*']),
            ]),
            self::group('سیستم', 'settings', [
                self::link('settings.manage', 'تنظیمات سایت', 'settings', 'admin.settings', ['admin.settings*']),
                self::link('settings.manage', 'فونت‌ها', 'type', 'admin.fonts', ['admin.fonts*']),
                self::link('templates.manage', 'متعلقات قالب‌ها', 'folder', 'admin.theme-folders', ['admin.theme-folders*']),
                self::link('diagnostics.view', 'خطاها', 'triangle-alert', 'admin.errors', ['admin.errors*']),
                ['label' => 'زباله‌دان', 'icon' => 'trash-2', 'url' => route('admin.trash'), 'routes' => ['admin.trash*']],
            ]),
        ];

        return array_values(array_filter($menu));
    }

    /** A link shown only to users holding $permission. */
    private static function link(string $permission, string $label, string $icon, string $route, array $routes): ?array
    {
        return Gate::allows($permission) ? ['label' => $label, 'icon' => $icon, 'url' => route($route), 'routes' => $routes] : null;
    }

    /** A group; dropped when none of its links is allowed. `current` tells the layout to open it. */
    private static function group(string $label, string $icon, array $items): ?array
    {
        $items = array_values(array_filter($items));
        if ($items === []) {
            return null;
        }
        foreach ($items as &$item) {
            $item['current'] = self::isCurrent($item);
        }

        return ['label' => $label, 'icon' => $icon, 'items' => $items, 'current' => in_array(true, array_column($items, 'current'), true)];
    }

    /** Is this menu link the page being shown? (A record link is current only for its own type.) */
    public static function isCurrent(array $item): bool
    {
        $request = request();
        if (! $request->routeIs(...$item['routes'])) {
            return false;
        }

        return ! isset($item['type']) || ($request->route('type') ?? $request->route('record')?->type) === $item['type'];
    }
}
