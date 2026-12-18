<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{ListFilter, RevisionList, Siblings};
use App\Http\Controllers\Controller;
use App\Models\{Locale, Module, ModuleView, Page, Site};
use App\Modules\ModuleRegistry;
use App\Rendering\{ModuleRenderer, RenderContext};
use App\Support\CspNonce;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Module views («نما»: Mustache + css + js). Super admin only (views.manage): this is code.
 * Presets ship with the CMS: they can be duplicated but not edited or deleted.
 * List/search (also over the markup), create, edit with history, duplicate, delete, preview with a chosen module.
 * Renders: resources/views/admin/views/{index,form}.blade.php.
 */
class ViewAdminController extends Controller
{
    public function index(Request $request): View
    {
        $query = ListFilter::apply(ModuleView::query(), $request, ['title', 'name', 'html', 'css', 'js'], ['module_type' => array_keys(ModuleRegistry::all())], ['id', 'title', 'name']);

        return view('admin.views.index', ['views' => $query->paginate(30)->withQueryString(), 'types' => array_keys(ModuleRegistry::all())]);
    }

    public function create(): View
    {
        return $this->form(new ModuleView);
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('admin.views.edit', $this->save($request, new ModuleView))->with('status', 'نما ساخته شد.');
    }

    public function edit(ModuleView $view): View
    {
        return $this->form($view);
    }

    public function update(Request $request, ModuleView $view): RedirectResponse
    {
        if ($view->is_preset) {
            return back()->withErrors(['preset' => 'نمای آماده ویرایش نمی‌شود؛ از آن کپی بگیرید.']);
        }
        $this->save($request, $view);

        return back()->with('status', 'ذخیره شد.');
    }

    public function duplicate(ModuleView $view): RedirectResponse
    {
        return redirect()->route('admin.views.edit', $view->duplicate())->with('status', 'کپی ساخته شد.');
    }

    public function destroy(ModuleView $view): RedirectResponse
    {
        if ($view->is_preset) {
            return back()->withErrors(['delete' => 'نمای آماده حذف نمی‌شود.']);
        }
        // The confirm dialog already listed the modules using it. They keep pointing at it but print their type's default view while it is in
        // the trash (a trashed view is not found), so a restore reconnects them; the purge sets their view to none (foreign key).
        $view->delete();

        return redirect()->route('admin.views')->with('status', 'نما به زباله‌دان رفت و تا '.config('cms.trash_days').' روز قابل بازگردانی است.');
    }

    public function restore(ModuleView $view, int $version): RedirectResponse
    {
        $view->restoreRevision($version);

        return back()->with('status', "نسخهٔ {$version} بازگردانده شد.");
    }

    /** The saved view printing a chosen module's data (?module=id), inside a bare document; saves nothing. */
    public function preview(Request $request, ModuleView $view, ModuleRenderer $renderer, CspNonce $nonce): Response
    {
        $module = Module::query()->findOrFail($request->query('module'));
        $module->setRelation('view', $view);
        $language = Site::query()->whereKey(Site::defaultId())->value('default_language');
        $page = new Page(['site_id' => Site::defaultId(), 'language' => $language, 'name' => 'preview', 'slug' => 'preview']);
        $context = new RenderContext;
        $body = $renderer->render($module, $page, Locale::query()->where(['site_id' => Site::defaultId(), 'code' => $language])->value('calendar') ?? 'gregorian', $context);

        return response()->view('site.document', [
            'lang' => $language, 'dir' => 'ltr', 'title' => $view->title, 'document' => null,
            'headHtml' => '<style nonce="'.$nonce->value.'">'.implode("\n", $context->css).'</style>', 'endHtml' => '<script nonce="'.$nonce->value.'">'.implode("\n", $context->js).'</script>',
            'body' => $body ?? '<p>نما خطا داد؛ کد خطا در «خطاها» ثبت شد: '.e(collect($context->errors)->pluck('code')->implode(', ')).'</p>',
            'nonce' => $nonce->value, 'errors' => $context->errors,
        ]);
    }

    private function form(ModuleView $view): View
    {
        return view('admin.views.form', [
            'siblings' => Siblings::views(),
            'view' => $view,
            'revisions' => $view->exists ? RevisionList::for($view) : [],
            'types' => array_keys(ModuleRegistry::all()),
            'modules' => Module::query()->orderBy('id')->get(['id', 'title', 'type_key']),
            'usedBy' => $view->exists ? Module::withTrashed()->where('view_id', $view->id)->get(['id', 'title'])->map(fn ($m) => ($m->title ?: '#'.$m->id).($m->trashed() ? ' (در زباله‌دان)' : ''))->all() : [],
        ]);
    }

    private function save(Request $request, ModuleView $view): ModuleView
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100', Rule::unique('views', 'name')->where('site_id', Site::defaultId())->ignore($view->id)],
            'module_type' => ['nullable', Rule::in(array_keys(ModuleRegistry::all()))],
            'html' => ['required', 'string'],
            'css' => ['nullable', 'string'],
            'js' => ['nullable', 'string'],
            'settings_schema' => ['nullable', 'string', 'max:5000'],
        ]);
        $data['settings_schema'] = $this->parseSchema((string) ($data['settings_schema'] ?? ''));

        return tap($view->fill($data + ['updated_by' => Auth::id()] + ($view->exists ? [] : ['created_by' => Auth::id()])))->save();
    }

    /**
     * The settings a view offers its modules, as JSON: [{"key":"columns","label":"ستون‌ها","type":"number","default":3}].
     * types: text, number, bool, select (with "options": [...]). Printed in the module form, available to Mustache as {{settings.key}}.
     *
     * @return list<array<string, mixed>>|null
     */
    private function parseSchema(string $json): ?array
    {
        if (trim($json) === '') {
            return null;
        }
        $fields = json_decode($json, true);
        $valid = is_array($fields) && array_is_list($fields) && collect($fields)->every(fn ($f) => is_array($f)
            && preg_match('/^[a-z][a-z0-9_]{0,30}$/', (string) ($f['key'] ?? '')) === 1 && ($f['key'] ?? '') !== 'order'
            && is_string($f['label'] ?? null) && in_array($f['type'] ?? null, ['text', 'number', 'bool', 'select'], true)
            && (($f['type'] ?? null) !== 'select' || (is_array($f['options'] ?? null) && $f['options'] !== [])));
        $valid || throw ValidationException::withMessages(['settings_schema' => 'JSON نامعتبر: فهرستی از {"key":"a_b","label":"...","type":"text|number|bool|select","options":[..] برای select,"default":..}؛ کلید «order» رزرو است.']);

        return $fields;
    }
}
