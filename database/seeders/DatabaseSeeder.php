<?php

namespace Database\Seeders;

use App\Models\{Locale, ModuleView, Role, Site, User};
use App\Modules\ModuleRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /** Idempotent: safe to run again. Creates the site, its two starter locales, one preset view per module type, the super admin role and the first admin. */
    public function run(): void
    {
        // All-or-nothing: a half-seeded installation (site without locales or admin) is worse than none.
        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        $site = Site::firstOrCreate(['id' => 1], ['name' => config('app.name'), 'default_language' => 'fa']);

        Locale::firstOrCreate(['site_id' => $site->id, 'code' => 'fa'], ['name' => 'فارسی', 'direction' => 'rtl', 'calendar' => 'jalali', 'is_default' => true]);
        Locale::firstOrCreate(['site_id' => $site->id, 'code' => 'en'], ['name' => 'English', 'direction' => 'ltr', 'calendar' => 'gregorian']);

        // One preset view per module type: copies of the built-in default views, to be duplicated and customised.
        foreach (ModuleRegistry::all() as $type) {
            ModuleView::firstOrCreate(['site_id' => $site->id, 'name' => 'preset-'.$type->key], ['title' => $type->label.' (preset)', 'module_type' => $type->key, 'is_preset' => true, 'html' => $type->defaultViewHtml()]);
        }

        // Built-in content / archive / print views of a module, to be duplicated and customised too.
        foreach (['content', 'archive', 'print'] as $kind) {
            ModuleView::firstOrCreate(['site_id' => $site->id, 'name' => 'preset-'.$kind], ['title' => ucfirst($kind).' (preset)', 'kind' => $kind, 'is_preset' => true, 'html' => ModuleRegistry::kindHtml($kind)]);
        }

        $role = Role::firstOrCreate(['key' => Role::SUPER_ADMIN], ['name' => 'Super admin', 'is_system' => true]);

        $email = (string) env('ADMIN_EMAIL', 'admin@example.com');
        if (! User::where('email', $email)->exists()) {
            $password = (string) env('ADMIN_PASSWORD') ?: Str::password(20, symbols: false);
            User::create(['name' => 'Admin', 'email' => $email, 'password' => $password, 'role_id' => $role->id]);
            $this->command?->info("First admin: {$email} / {$password}  (shown once; change it)");
        }
    }
}
