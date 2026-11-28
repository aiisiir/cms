<?php

namespace App\Providers;

use App\Auth\Permission;
use App\Models\{Category, Collection, Module, ModuleView, Page, Record, Role, Template, User};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Canonical and asset URLs must never depend on the request's Host header.
        if ($this->app->isProduction()) {
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }

        // Stable names for polymorphic rows (categorizables, revisions, audit_events) instead of class names.
        Relation::enforceMorphMap(['page' => Page::class, 'record' => Record::class, 'category' => Category::class, 'collection' => Collection::class, 'user' => User::class, 'role' => Role::class, 'template' => Template::class, 'view' => ModuleView::class, 'module' => Module::class]);

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
