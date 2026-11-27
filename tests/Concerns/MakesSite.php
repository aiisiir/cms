<?php

namespace Tests\Concerns;

use App\Models\{Collection, Locale, Page, Role, Site, User};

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
        return Page::create(['title' => $slug, 'slug' => $slug, ...$attrs]);
    }

    protected function collection(string $name = 'news'): Collection
    {
        return Collection::create(['type_key' => 'text', 'title' => $name, 'name' => $name]);
    }

    protected function user(string $roleKey, bool $active = true): User
    {
        $role = Role::firstOrCreate(['key' => $roleKey], ['name' => $roleKey]);

        return User::create(['name' => $roleKey, 'email' => $roleKey.'@example.test', 'password' => 'secret-pass-123', 'role_id' => $role->id, 'is_active' => $active]);
    }
}
