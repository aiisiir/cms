<?php

namespace App\Providers;

use App\Auth\Permission;
use App\Models\{Category, MediaAsset, Module, ModuleView, Page, Record, Role, Template, User};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Mustache\Engine;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // View engine. Views only ever receive plain arrays, so lambdas, dynamic names and template
        // inheritance are switched off (smaller attack surface); {{x}} escapes with ENT_QUOTES.
        // Compiled templates are cached by content hash, so editing a view in the panel takes effect at once.
        $this->app->singleton(Engine::class, fn () => new Engine([
            'cache' => storage_path('framework/mustache'),
            'entity_flags' => ENT_QUOTES,
            'lambdas' => false,
            'dynamic_names' => false,
            'inheritance' => false,
            'partials' => [],
        ]));
    }

    public function boot(): void
    {
        // Canonical and asset URLs must never depend on the request's Host header.
        if ($this->app->isProduction()) {
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }

        Paginator::defaultView('admin.partials.pagination'); // the only paginated screens are in the panel

        // Panel sign-in: 5 attempts a minute per e-mail+IP pair, so one account cannot be hammered and one IP cannot try many accounts quickly.
        RateLimiter::for('admin-login', fn (Request $r) => Limit::perMinute(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()));

        // Stable names for polymorphic rows (categorizables, revisions, audit_events) instead of class names.
        Relation::enforceMorphMap(['page' => Page::class, 'record' => Record::class, 'category' => Category::class, 'user' => User::class, 'role' => Role::class, 'template' => Template::class, 'view' => ModuleView::class, 'module' => Module::class, 'media' => MediaAsset::class]);

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
