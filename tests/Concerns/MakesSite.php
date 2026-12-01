<?php

namespace Tests\Concerns;

use App\Models\{Category, Locale, Module, ModulePlacement, Page, Record, Role, Site, Template, User};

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

    /** A leaf category: where records are put and what modules read. The same name gives the same category. */
    protected function category(string $name = 'news'): Category
    {
        return Category::firstOrCreate(['name' => $name], ['title' => $name]);
    }

    /** A record placed in the category with this id. */
    protected function makeRecord(int $categoryId, array $attrs = []): Record
    {
        return tap(Record::create(['type' => 'news', ...$attrs]), fn (Record $r) => $r->syncCategories([$categoryId]));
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

    /** A module; the attribute `category` (an id) sets the category it reads. */
    protected function module(string $title = 'Block', array $attrs = []): Module
    {
        $category = \Illuminate\Support\Arr::pull($attrs, 'category');

        return tap(Module::create(['type_key' => 'news', 'title' => $title, ...$attrs]), fn (Module $m) => $category && $m->syncCategories([$category]));
    }

    protected function place(Page $page, Module $module, string $part, int $position = 0): ModulePlacement
    {
        return ModulePlacement::create(['page_id' => $page->id, 'part_key' => $part, 'module_id' => $module->id, 'position' => $position]);
    }
}
