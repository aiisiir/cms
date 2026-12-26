<?php

namespace App\Http\Controllers\Admin;

use App\Services\{TemplateModules, ThemeFolders, ThemeZipException};
use App\Support\Audit;
use Illuminate\Http\{JsonResponse, UploadedFile};
use Illuminate\Support\Str;
use App\Support\TemplateLayout;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use App\Admin\{ListFilter, RevisionList, Siblings};
use App\Http\Controllers\Controller;
use App\Models\{Page, Site, Template};
use App\Rendering\PageRenderer;
use App\Support\TemplateHead;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Page templates (layouts with [{PART_x}] placeholders). Super admin only (templates.manage): this is code.
 * List/search (also over the markup), create, edit with history, duplicate, delete (refused while a page uses it), preview.
 * Renders: resources/views/admin/templates/{index,form}.blade.php.
 */
class TemplateAdminController extends Controller
{
    public function index(Request $request): View
    {
        $query = ListFilter::apply(Template::query()->withCount('pages'), $request, ['title', 'name', 'html', 'head_items', 'css', 'js'], [], ['id', 'title', 'name']);

        return view('admin.templates.index', ['templates' => $query->paginate(30)->withQueryString()]);
    }

    public function create(): View
    {
        return $this->form(new Template);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $t = $this->save($request, new Template);

        return $this->finish(redirect()->route('admin.templates.edit', $t)->with('status', 'قالب ساخته شد.'));
    }

    public function edit(Template $template): View
    {
        return $this->form($template);
    }

    public function update(Request $request, Template $template): RedirectResponse|JsonResponse
    {
        $this->save($request, $template);

        return $this->finish(back()->with('status', 'ذخیره شد.'));
    }

    public function duplicate(Template $template): RedirectResponse
    {
        return redirect()->route('admin.templates.edit', $template->duplicate())->with('status', 'کپی ساخته شد.');
    }

    public function destroy(Template $template): RedirectResponse
    {
        // Trashed pages still hold the template (foreign key), so they count too.
        $pages = Page::withTrashed()->where('template_id', $template->id)->get();
        if ($pages->isNotEmpty()) {
            return back()->withErrors(['delete' => 'حذف نمی‌شود، چون این صفحه‌ها از آن استفاده می‌کنند: '.$pages->map(fn ($p) => ($p->title ?: $p->name).($p->trashed() ? ' (در زباله‌دان)' : ''))->implode('، ').'.']);
        }
        $template->delete();

        return redirect()->route('admin.templates')->with('status', 'قالب به زباله‌دان رفت و تا '.config('cms.trash_days').' روز قابل بازگردانی است.'.($template->theme_name ? ' پوشهٔ متعلقات هم با آن می‌ماند و بعد از آن پاک می‌شود، مگر قالب دیگری از آن استفاده کند.' : ''));
    }

    public function restore(Template $template, int $version): RedirectResponse
    {
        $template->restoreRevision($version);

        return back()->with('status', "نسخهٔ {$version} بازگردانده شد.");
    }

    /** Live check of a folder name while typing (the real check is repeated on save): valid? taken by another template? folder already on disk? */
    public function themeName(Request $request): JsonResponse
    {
        $name = (string) $request->query('name');
        $valid = strlen($name) <= ThemeFolders::MAX_NAME && preg_match(ThemeFolders::NAME_RULE, $name) === 1;

        return response()->json([
            'valid' => $valid,
            'taken_by' => $valid ? ThemeFolders::takenBy($name, $request->integer('except') ?: null)?->title : null,
            'folder' => $valid && ThemeFolders::exists($name),
        ]);
    }

    /** The saved template around a chosen page's content (?page=id) or around empty parts; never saves anything. */
    public function preview(Request $request, Template $template, PageRenderer $renderer): Response
    {
        $source = Page::query()->find($request->query('page'));
        $page = $source ?? new Page(['site_id' => Site::defaultId(), 'language' => Site::query()->whereKey(Site::defaultId())->value('default_language'), 'name' => 'preview']);
        $page->setRelation('template', $template);

        return response()->view('site.document', $renderer->render($page));
    }

    private function form(Template $template): View
    {
        return view('admin.templates.form', [
            'siblings' => Siblings::templates(),
            'template' => $template,
            'revisions' => $template->exists ? RevisionList::for($template) : [],
            'headRows' => TemplateHead::toRows($template->head_items),
            'pages' => Page::query()->orderBy('title')->limit(100)->get(['id', 'title', 'name']),
            'themeLimits' => ['upload_max_filesize' => ini_get('upload_max_filesize'), 'zip' => class_exists(\ZipArchive::class)],
        ]);
    }

    private function save(Request $request, Template $template): Template
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100'],
            'mode' => ['required', Rule::in(Template::MODES)],
            'html' => ['required_unless:mode,json', 'nullable', 'string'],
            'layout' => ['nullable', 'string'],
            'confirm_risky' => ['nullable', 'boolean'],
            'module_mode' => ['nullable', Rule::in(['rebuild', 'keep', 'none'])],
            'head_items' => ['nullable', 'array', 'max:60'],
            'head_items.*' => ['array'],
            'css' => ['nullable', 'string'],
            'js' => ['nullable', 'string'],
            'theme_name' => ['required_if:mode,document', 'nullable', 'string', 'max:'.ThemeFolders::MAX_NAME, 'regex:'.ThemeFolders::NAME_RULE],
            'share_theme' => ['nullable', 'boolean'],
            'inline_events' => ['nullable', 'boolean'],
            'fonts' => ['nullable', 'array'],
            'fonts.*' => ['string', Rule::in(Site::query()->find(Site::defaultId())?->fontFamilies() ?? [])],
            'confirm_inline_events' => ['nullable', 'boolean'],
            'zip_mode' => ['nullable', Rule::in(['merge', 'replace', 'add'])],
        ], [
            'theme_name.required_if' => 'برای قالب HTML کامل، نام پوشهٔ متعلقات را وارد کنید.',
            'theme_name.regex' => 'نام پوشه فقط حروف کوچک انگلیسی، عدد، خط تیره و آندرلاین می‌تواند باشد (دو خط تیره پشت‌سر هم ممنوع است).',
            'theme_name.max' => 'نام پوشه حداکثر '.ThemeFolders::MAX_NAME.' نویسه باشد.',
        ]);
        [$themeName, $upload] = $this->theme($request, $template, $data);
        try {
            $data['head_items'] = TemplateHead::fromRows($data['head_items'] ?? []);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['head_items' => $e->getMessage()]);
        }
        $layout = null;
        if ($data['mode'] === 'json') { // page builder: the html is generated from the JSON and cannot be written by hand
            try {
                $layout = TemplateLayout::parse(trim((string) ($data['layout'] ?? '')) ?: TemplateLayout::STARTER);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['layout' => $e->getMessage()]);
            }
            $data['html'] = TemplateLayout::html($layout);
            $risky = TemplateLayout::risky($layout);
            $pages = $template->exists && TemplateLayout::modules($layout) !== [] ? $template->pages()->count() : 0;
            if (($risky && ! $request->boolean('confirm_risky')) || ($pages && ! $request->filled('module_mode'))) { // ask first, the form shows the questions
                throw new HttpResponseException(back()->withInput()->with('layout_ask', ['risky' => $risky, 'pages' => $pages]));
            }
        }
        $data['layout'] = $layout;
        $data['layout_css'] = $request->boolean('layout_css');
        $data['css_enabled'] = $request->boolean('css_enabled');
        $data['js_enabled'] = $request->boolean('js_enabled');
        $data['fonts'] = $data['fonts'] ?? [];
        $data['inline_events'] = $request->boolean('inline_events');
        if ($data['inline_events'] && ! $template->inline_events && ! $request->boolean('confirm_inline_events')) { // turning it on is a security decision: the form asks first, the server insists
            throw ValidationException::withMessages(['inline_events' => 'روشن‌کردن رویدادهای درون‌خطی باید با تأیید خطر انجام شود.']);
        }

        $oldTheme = $template->theme_name;
        $template->fill(Arr::except($data, ['confirm_risky', 'module_mode', 'share_theme', 'zip_mode', 'confirm_inline_events']) + ['updated_by' => Auth::id()] + ($template->exists ? [] : ['created_by' => Auth::id()]))->save();
        if ($themeName) { // the folder follows a renamed template when nothing else needs the old one; the code of the template is never touched
            $oldTheme && app(ThemeFolders::class)->move($template, $oldTheme, $themeName);
            $upload && $this->extractZip($upload, $template, $themeName, $request->input('zip_mode', 'replace'));
        }
        if ($layout && $request->filled('module_mode')) {
            $template->pages->each(fn ($page) => app(TemplateModules::class)->apply($template, $page, $request->input('module_mode')));
        }

        return $template;
    }

    /**
     * The folder name and the zip of a full-HTML template, checked before anything is saved. Other modes ignore both (and keep their stored name).
     *
     * @return array{0: ?string, 1: ?UploadedFile}
     */
    private function theme(Request $request, Template $template, array &$data): array
    {
        if ($data['mode'] !== 'document') {
            unset($data['theme_name']);

            return [null, null];
        }
        $name = $data['theme_name'] ?? null;
        if ($name && ($other = ThemeFolders::takenBy($name, $template->id)) && ! $request->boolean('share_theme')) {
            throw ValidationException::withMessages(['theme_name' => "این نام برای قالب «{$other->title}» انتخاب شده است. اگر می‌خواهید این قالب هم به همان پوشه اشاره کند، تیک «اشتراک» را بزنید؛ وگرنه نام دیگری بگذارید."]);
        }
        $upload = $request->file('theme_zip');
        if (! $upload) {
            return [$name, null];
        }
        $error = match (true) {
            ! $upload->isValid() => $this->uploadError($upload),
            strtolower($upload->getClientOriginalExtension()) !== 'zip' => 'فایل باید پسوند zip داشته باشد.',
            ! $name => 'برای آپلود زیپ، نام پوشه لازم است.',
            ThemeFolders::exists($name) && ! $request->filled('zip_mode') => 'پوشه از قبل فایل دارد؛ انتخاب کنید ادغام شود، قبلی حذف و جایگزین شود، یا فقط فایل‌های جدید اضافه شوند.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages([$request->filled('zip_mode') || ! $name || ! ThemeFolders::exists($name) ? 'theme_zip' : 'zip_mode' => $error]);
        }

        return [$name, $upload];
    }

    /** The zip form uploads with fetch to show progress: it gets the address to go to (the flash messages wait in the session for that next page). */
    private function finish(RedirectResponse $redirect): RedirectResponse|JsonResponse
    {
        return request()->wantsJson() ? response()->json(['redirect' => $redirect->getTargetUrl()]) : $redirect;
    }

    private function uploadError(UploadedFile $file): string
    {
        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'حجم فایل از محدودیت PHP این سرور (upload_max_filesize = '.ini_get('upload_max_filesize').') بیشتر است؛ حجم زیپ را کم کنید یا در هاست این مقدار را بالا ببرید.',
            UPLOAD_ERR_PARTIAL => 'فایل ناقص بارگذاری شد؛ دوباره تلاش کنید.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'سرور نتوانست فایل موقت را بنویسد.',
            default => 'بارگذاری فایل ناموفق بود.',
        };
    }

    /** Extracts the zip into public/theme/{name}; a refused zip leaves the folder as it was and the template saved. Everything is audited. */
    private function extractZip(UploadedFile $zip, Template $template, string $name, string $mode): void
    {
        $meta = ['folder' => $name, 'mode' => $mode, 'zip' => Str::limit((string) preg_replace('/[^\p{L}\p{N}._-]/u', '_', $zip->getClientOriginalName()), 100, ''), 'zip_bytes' => $zip->getSize()];
        try {
            $result = ThemeFolders::extractor()->extract($zip->getRealPath(), ThemeFolders::path($name), $mode);
        } catch (ThemeZipException $e) {
            Audit::log('template.theme_zip_refused', $template, $meta + ['reason' => $e->getMessage()]);

            throw new HttpResponseException($this->finish(redirect()->route('admin.templates.edit', $template)->withErrors(['theme_zip' => 'زیپ رد شد و چیزی استخراج نشد: '.$e->getMessage()])->with('status', 'قالب ذخیره شد، اما زیپ استخراج نشد.')));
        }
        Audit::log('template.theme_zip', $template, $meta + ['files' => $result['files'], 'bytes' => $result['bytes'], 'skipped' => array_slice($result['skipped'], 0, 100), 'skipped_count' => count($result['skipped']), 'warnings' => $result['warnings']]);
        session()->flash('theme_report', ['folder' => $name] + $result);
    }
}
