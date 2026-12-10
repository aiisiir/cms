<?php

namespace App\Admin;

use App\Models\{Category, Module, ModuleView, Page, Record, Role, Template, User};

/**
 * The list of similar items shown beside a panel form (pages beside the page form, records of the same type beside a record...).
 * Each entry: id, title, edit URL and optionally view (public page / preview) and layout (module arrangement) URLs.
 * Used by the form() method of each admin controller; rendered by admin/partials/siblings. Capped, because it is a shortcut list, not the list screen.
 */
final class Siblings
{
    private const LIMIT = 200;

    public static function pages(): array
    {
        return Page::query()->orderBy('title')->limit(self::LIMIT)->get()->map(fn (Page $p) => [
            'id' => $p->id, 'title' => $p->title ?: $p->name, 'edit' => route('admin.pages.edit', $p),
            'view' => '/'.$p->language.($p->is_home ? '' : '/'.$p->slug), 'layout' => route('admin.pages.layout', $p),
        ])->all();
    }

    public static function records(string $type): array
    {
        return Record::query()->where('type', $type)->latest('id')->limit(self::LIMIT)->get()->map(fn (Record $r) => ['id' => $r->id, 'title' => $r->title ?: $r->name, 'edit' => route('admin.records.edit', $r)])->all();
    }

    public static function templates(): array
    {
        return Template::query()->orderBy('title')->limit(self::LIMIT)->get()->map(fn (Template $t) => ['id' => $t->id, 'title' => $t->title, 'edit' => route('admin.templates.edit', $t), 'view' => route('admin.templates.preview', $t)])->all();
    }

    public static function views(): array
    {
        return ModuleView::query()->orderBy('title')->limit(self::LIMIT)->get()->map(fn (ModuleView $v) => ['id' => $v->id, 'title' => $v->title, 'edit' => route('admin.views.edit', $v), 'view' => route('admin.views.preview', $v)])->all();
    }

    public static function modules(): array
    {
        // title first (it tells modules of one type apart); under it the type and where the module sits: "page / part"
        return Module::query()->with('placements.page:id,title,name')->orderBy('title')->limit(self::LIMIT)->get()->map(function (Module $m) {
            $first = $m->placements->first();
            $where = $first?->page ? ($first->page->title ?: $first->page->name).' / '.$first->part_key.($m->placements->count() > 1 ? ' (+'.($m->placements->count() - 1).')' : '') : 'در صفحه‌ای نیست';

            return ['id' => $m->id, 'title' => $m->title ?: '#'.$m->id, 'meta' => $m->type_key.' · '.$where, 'edit' => route('admin.modules.edit', $m)];
        })->all();
    }

    public static function categories(): array
    {
        return Category::query()->orderBy('title')->limit(self::LIMIT)->get()->map(fn (Category $c) => ['id' => $c->id, 'title' => $c->title, 'edit' => route('admin.categories.edit', $c)])->all();
    }

    public static function users(): array
    {
        return User::query()->orderBy('name')->limit(self::LIMIT)->get()->map(fn (User $u) => ['id' => $u->id, 'title' => $u->name, 'edit' => route('admin.users.edit', $u)])->all();
    }

    public static function roles(): array
    {
        return Role::query()->orderBy('name')->limit(self::LIMIT)->get()->map(fn (Role $r) => ['id' => $r->id, 'title' => $r->name, 'edit' => route('admin.roles.edit', $r)])->all();
    }
}
