<?php

namespace Tests\Concerns;

use App\Models\{Locale, Module, ModulePlacement, ModuleView, Page, Role, Site, Template, User};
use App\Modules\ModuleRegistry;

trait MakesSite
{
    protected function site(): Site
    {
        $site = Site::create(['name' => 'Test', 'default_language' => 'fa']);
        Locale::create(['site_id' => $site->id, 'code' => 'fa', 'name' => 'Persian', 'is_default' => true]);
        Locale::create(['site_id' => $site->id, 'code' => 'en', 'name' => 'English', 'direction' => 'ltr', 'calendar' => 'gregorian']);

        return $site;
    }

    protected function page(string $slug, array $attrs = []): Page
    {
        return Page::create(['title' => $slug, 'name' => $slug, 'slug' => $slug, ...$attrs]);
    }

    protected function user(string $roleKey, bool $active = true): User
    {
        $role = Role::firstOrCreate(['key' => $roleKey], ['name' => $roleKey]);

        return User::create(['name' => $roleKey, 'email' => $roleKey.'@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => $active]);
    }

    protected function template(string $html = '<main>[{PART_hero}]</main><footer>[{PART_footer}]</footer>', string $name = 'main'): Template
    {
        return Template::create(['title' => $name, 'name' => $name, 'html' => $html]);
    }

    protected function module(string $title = 'Block', array $attrs = []): Module
    {
        return Module::create(['type_key' => 'news', 'title' => $title, 'view_id' => $this->typeView('news')->id, ...$attrs]);
    }

    /** A module without a view shows the parameters view, so tests that look at a type's normal markup give it that markup as a view. */
    protected function typeView(string $type): ModuleView
    {
        return ModuleView::firstOrCreate(['name' => 'test-'.$type], ['title' => $type, 'module_type' => $type, 'html' => ModuleRegistry::get($type)->defaultViewHtml()]);
    }

    protected function place(Page $page, Module $module, string $part, int $position = 0): ModulePlacement
    {
        return ModulePlacement::create(['page_id' => $page->id, 'part_key' => $part, 'module_id' => $module->id, 'position' => $position]);
    }
}
