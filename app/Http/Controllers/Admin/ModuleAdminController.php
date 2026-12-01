<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{CategoryOptions, ListFilter};
use App\Http\Controllers\Controller;
use App\Models\{Module, ModuleView};
use App\Modules\ModuleRegistry;
use App\Rendering\{ModuleData, Preview};
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Modules: a type + a record source (the chosen leaf categories) + views (list, content, archive, print). Where a module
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

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('admin.modules.edit', $this->save($request, new Module))->with('status', 'ماژول ساخته شد. «کد جاسازی» را می‌توانید در محتوا بگذارید.');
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

    public function destroy(Module $module): RedirectResponse
    {
        $module->delete();

        return redirect()->route('admin.modules')->with('status', 'ماژول به زباله‌دان رفت؛ جایگاه‌هایش در صفحه‌ها پنهان می‌ماند و با بازگردانی برمی‌گردد.');
    }

    /** One kind of the module's views alone in a bare document (?kind=list|content|archive|print, ?record=id, ?page=n); saves nothing. */
    public function preview(Request $request, Module $module, Preview $preview): Response
    {
        $kind = $request->query('kind', 'list');
        abort_unless(in_array($kind, ModuleRegistry::VIEW_KINDS, true), 404);

        return response()->view('site.document', $preview->module($module, $kind, $request->integer('record') ?: null, $request->integer('page', 1)));
    }

    private function form(Module $module): View
    {
        return view('admin.modules.form', [
            'module' => $module,
            'types' => array_keys(ModuleRegistry::all()),
            'views' => ModuleView::query()->orderBy('title')->get(['id', 'title', 'kind', 'module_type']),
            'schemas' => ModuleView::query()->whereNotNull('settings_schema')->get(['id', 'settings_schema']),
            'orders' => array_keys(ModuleData::ORDERS),
            'iconsText' => collect($module->icons ?? [])->map(fn ($i) => ($i['icon'] ?? '').(($i['enabled'] ?? true) ? '' : '|off'))->implode("\n"),
            'categoryOptions' => CategoryOptions::leaves(),
            'categoryIds' => $module->exists ? $module->categories()->pluck('categories.id')->all() : [],
            'pages' => $module->exists ? $module->placements()->with('page:id,title,name')->get()->pluck('page')->filter()->unique('id') : collect(),
        ]);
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
            'view_id' => ['nullable', 'integer', Rule::exists('views', 'id')->where('kind', 'list')],
            'content_view_id' => ['nullable', 'integer', Rule::exists('views', 'id')->where('kind', 'content')],
            'archive_view_id' => ['nullable', 'integer', Rule::exists('views', 'id')->where('kind', 'archive')],
            'print_view_id' => ['nullable', 'integer', Rule::exists('views', 'id')->where('kind', 'print')],
            'archive_enabled' => ['nullable', 'boolean'],
            'archive_mode' => ['nullable', Rule::in(['paged', 'lazy'])],
            'archive_per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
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
        $data += ['title' => null, 'record_limit' => null, 'view_id' => null, 'content_view_id' => null, 'archive_view_id' => null, 'print_view_id' => null, 'archive_mode' => 'paged', 'archive_per_page' => 20, 'categories' => []];
        foreach (['show_title', 'is_enabled', 'show_date', 'archive_enabled'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['settings'] = collect($schema)->mapWithKeys(fn ($f) => [$f['key'] => $f['type'] === 'bool' ? $request->boolean("settings.{$f['key']}") : ($data['settings'][$f['key']] ?? $f['default'] ?? null)])->when($data['order'] ?? null, fn ($s, $o) => $s->put('order', $o))->all();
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
