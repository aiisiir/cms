<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{CategoryOptions, ListFilter, Siblings};
use App\Http\Controllers\Controller;
use App\Models\{Module, ModuleView, Page};
use App\Modules\ModuleRegistry;
use App\Services\{ModuleScaffold, PageCopier};
use App\Rendering\ModuleData;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{Auth, DB, Gate};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Modules: a type (it also names the records shown: all of that type in the page's language) + an optional leaf-category filter + a view. Where a module
 * appears is decided on each page's layout screen; this screen never touches placements.
 * Delete = trash (restorable); the message lists the pages it is placed on. Permission modules.manage.
 * Renders: resources/views/admin/modules/{index,form}.blade.php.
 */
class ModuleAdminController extends Controller
{
    public function index(Request $request): View
    {
        $types = array_keys(ModuleRegistry::all());
        $query = ListFilter::apply(Module::query()->withCount('placements'), $request, ['title'], ['type_key' => $types], ['id', 'title', 'type_key']);

        return view('admin.modules.index', ['modules' => $query->paginate(30)->withQueryString(), 'types' => $types]);
    }

    public function create(): View
    {
        return $this->form(new Module);
    }

    public function store(Request $request, ModuleScaffold $scaffold): RedirectResponse
    {
        $module = DB::transaction(function () use ($request, $scaffold): Module {
            $module = $this->save($request, new Module);
            $scaffold->apply($module);

            return $module;
        });

        return redirect()->route('admin.modules.edit', $module)->with('status', 'ماژول ساخته شد. «کد جاسازی» را می‌توانید در محتوا بگذارید.');
    }

    public function edit(Module $module): View
    {
        return $this->form($module);
    }

    public function update(Request $request, Module $module): RedirectResponse
    {
        $this->save($request, $module);

        return back()->with('status', 'ذخیره شد.');
    }

    /** The gear popup and on/off switch of the layout screen: only the fields sent change (categories and the view's own settings stay). */
    public function quick(Request $request, Module $module, ModuleScaffold $scaffold): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'show_title' => ['boolean'],
            'is_enabled' => ['boolean'],
            'show_date' => ['boolean'],
            'record_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'view_id' => ['nullable', 'integer', 'exists:views,id'],
            'icons' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['boolean'], // show the records' files to the view (off = the files are not even queried)
            'view_html' => ['nullable', 'string'], // the module's view code, edited from the gear popup (super admin only)
            'view_css' => ['nullable', 'string'],
            'view_js' => ['nullable', 'string'],
            'own_view' => ['boolean'], // the «نمای اختصاصی» button was used: this module gets its own copy of the view, made from own_name / own_html / own_css / own_js
            'own_name' => ['nullable', 'string', 'max:255'],
            'own_html' => ['nullable', 'string'],
            'own_css' => ['nullable', 'string'],
            'own_js' => ['nullable', 'string'],
            'categories_sent' => ['boolean'], // the gear/category popups send the whole choice, so "none ticked" is a choice too
            'categories' => ['array'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ]);
        $ids = $request->boolean('categories_sent') ? $data['categories'] ?? [] : null;
        $code = Arr::only($data, ['view_html', 'view_css', 'view_js']);
        $own = $request->boolean('own_view') ? ['name' => $data['own_name'] ?? null, 'code' => ['view_html' => $data['own_html'] ?? null, 'view_css' => $data['own_css'] ?? null, 'view_js' => $data['own_js'] ?? null]] : null;
        unset($data['categories'], $data['categories_sent'], $data['own_view'], $data['own_name'], $data['own_html'], $data['own_css'], $data['own_js'], $data['view_html'], $data['view_css'], $data['view_js']);
        array_key_exists('attachments', $data) && $data['settings'] = ['attachments' => $data['attachments']] + ($module->settings ?? []);
        unset($data['attachments']);
        array_key_exists('icons', $data) && $data['icons'] = $this->parseIcons((string) $data['icons']);
        $module->update($data + ['updated_by' => Auth::id()]);
        $own && $this->giveOwnView($module->fresh('view'), $scaffold, $own['name']) && ($code = $own['code']);
        $code === [] || $this->saveViewCode($module->fresh(), $code);
        try {
            $ids !== null && $module->syncCategories($ids);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
        }

        return back()->with('status', 'ماژول ذخیره شد.');
    }

    /** @return true so the caller can switch to the new view's code */
    private function giveOwnView(Module $module, ModuleScaffold $scaffold, ?string $name): bool
    {
        Gate::authorize('views.manage');
        $module->view ?? throw ValidationException::withMessages(['view_html' => 'ماژول نما ندارد؛ اول یک نما انتخاب کنید.']);
        $scaffold->ownView($module, Page::query()->whereHas('placements', fn ($q) => $q->where('module_id', $module->id))->first(), $name);

        return true;
    }

    /** The Mustache/CSS/JS fields of the gear popup write into the module's own view (shared by every module that uses it). A shipped preset is never edited. */
    private function saveViewCode(Module $module, array $code): void
    {
        Gate::authorize('views.manage');
        $view = $module->view ?? throw ValidationException::withMessages(['view_html' => 'ماژول نما ندارد؛ اول یک نما انتخاب کنید.']);
        $view->is_preset && throw ValidationException::withMessages(['view_html' => 'نمای آماده ویرایش نمی‌شود؛ از آن کپی بگیرید.']);
        array_key_exists('view_html', $code) && blank($code['view_html']) && throw ValidationException::withMessages(['view_html' => 'کد Mustache نما نمی‌تواند خالی باشد.']);
        $view->update(['updated_by' => Auth::id()] + array_filter(['html' => $code['view_html'] ?? null, 'css' => $code['view_css'] ?? null, 'js' => $code['view_js'] ?? null], fn ($v, $k) => array_key_exists('view_'.$k, $code), ARRAY_FILTER_USE_BOTH));
    }

    /** One-click independent copy (same settings and category filter), not placed on any page. */
    public function duplicate(Module $module, PageCopier $copier): RedirectResponse
    {
        $copy = $copier->cloneModule($module);
        $copy->update(['title' => ($copy->title ?: '#'.$module->id).' (کپی)']);

        return redirect()->route('admin.modules.edit', $copy)->with('status', 'کپی ساخته شد.');
    }

    public function destroy(Module $module): RedirectResponse
    {
        $module->delete();

        return redirect()->route('admin.modules')->with('status', 'ماژول به زباله‌دان رفت؛ جایگاه‌هایش در صفحه‌ها پنهان می‌ماند و با بازگردانی برمی‌گردد.');
    }

    private function form(Module $module): View
    {
        return view('admin.modules.form', [
            'siblings' => Siblings::modules(),
            'module' => $module,
            'types' => array_keys(ModuleRegistry::all()),
            'views' => ModuleView::query()->orderBy('title')->get(['id', 'title', 'module_type']),
            'schemas' => ModuleView::query()->whereNotNull('settings_schema')->get(['id', 'settings_schema']),
            'orders' => array_keys(ModuleData::ORDERS),
            'iconsText' => collect($module->icons ?? [])->map(fn ($i) => ($i['icon'] ?? '').(($i['enabled'] ?? true) ? '' : '|off'))->implode("\n"),
            'categoryOptions' => CategoryOptions::leaves(),
            'categoryIds' => $module->exists ? $module->categories()->pluck('categories.id')->all() : [],
            'pageTree' => $module->exists ? $this->pageTree($module) : collect(),
            'placedIds' => $module->exists ? $module->placements()->pluck('page_id')->unique()->all() : [],
        ]);
    }

    /** The pages this module is placed on, each under its ancestors: [parent id (0 = top) => pages]. */
    private function pageTree(Module $module): \Illuminate\Support\Collection
    {
        $all = Page::query()->get(['id', 'parent_id', 'title', 'name'])->keyBy('id');
        $keep = [];
        foreach ($module->placements()->pluck('page_id') as $id) {
            for ($p = $all[$id] ?? null; $p && ! isset($keep[$p->id]); $p = $all[$p->parent_id] ?? null) {
                $keep[$p->id] = true;
            }
        }

        return $all->only(array_keys($keep))->groupBy(fn ($p) => $p->parent_id ?? 0);
    }

    /** Validates and writes the module, its settings and its category filter in ONE transaction. */
    private function save(Request $request, Module $module): Module
    {
        // The chosen view decides which extra settings exist (its settings_schema).
        $schema = ModuleView::query()->whereKey($request->input('view_id'))->value('settings_schema') ?? [];
        $data = $request->validate([
            // The type is chosen once: changing it later could leave a view made for another type.
            'type_key' => [$module->exists ? 'prohibited' : 'required', Rule::in(array_keys(ModuleRegistry::all()))],
            'title' => ['nullable', 'string', 'max:255'],
            'show_title' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
            'show_date' => ['nullable', 'boolean'],
            'record_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'view_id' => ['nullable', 'integer', 'exists:views,id'],
            'order' => ['nullable', Rule::in(array_keys(ModuleData::ORDERS))],
            'icons' => ['nullable', 'string', 'max:2000'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ] + collect($schema)->mapWithKeys(fn ($f) => ["settings.{$f['key']}" => match ($f['type']) {
            'number' => ['nullable', 'numeric'],
            'bool' => ['nullable', 'boolean'],
            'select' => ['nullable', Rule::in($f['options'] ?? [])],
            default => ['nullable', 'string', 'max:500'],
        }])->all());
        // A browser omits unchecked boxes and empty fields.
        $data += ['title' => null, 'record_limit' => null, 'view_id' => null, 'categories' => []];
        foreach (['show_title', 'is_enabled', 'show_date'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['settings'] = collect($schema)->mapWithKeys(fn ($f) => [$f['key'] => $f['type'] === 'bool' ? $request->boolean("settings.{$f['key']}") : ($data['settings'][$f['key']] ?? $f['default'] ?? null)])->when($data['order'] ?? null, fn ($s, $o) => $s->put('order', $o))->put('attachments', $request->boolean('attachments'))->put('inspect', $request->boolean('inspect'))->all();
        $data['icons'] = $this->parseIcons((string) ($data['icons'] ?? ''));

        return DB::transaction(function () use ($data, $module): Module {
            $module->fill(collect($data)->except(['categories', 'order'])->all() + ['updated_by' => Auth::id()] + ($module->exists ? [] : ['created_by' => Auth::id()]))->save();
            try {
                $module->syncCategories($data['categories']);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
            }

            return $module;
        });
    }

    /**
     * One icon per line: a name or an address, optionally followed by |off to keep it listed but hidden.
     *
     * @return list<array{icon: string, enabled: bool}>
     */
    private function parseIcons(string $text): array
    {
        $icons = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            [$icon, $flag] = array_pad(explode('|', trim($line), 2), 2, '');
            if ($icon === '') {
                continue;
            }
            if (! preg_match('~^[A-Za-z0-9_./:#-]{1,200}$~', $icon) || (str_contains($icon, ':') && ModuleData::safeUrl($icon) === null)) {
                throw ValidationException::withMessages(['icons' => "آیکن نامعتبر: «{$icon}»"]);
            }
            $icons[] = ['icon' => $icon, 'enabled' => $flag !== 'off'];
        }

        return $icons;
    }
}
