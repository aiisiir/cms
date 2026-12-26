<?php

namespace App\Http\Controllers\Admin;

use App\Services\TemplateModules;
use App\Support\TemplateLayout;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Http\Controllers\Controller;
use App\Models\{Locale, Page, Site, Template};
use App\Admin\{CategoryOptions, Siblings};
use App\Services\PageCopier;
use App\Support\TemplateHead;
use App\Support\Slug;
use Illuminate\Http\{RedirectResponse, Request};
use App\Admin\RevisionList;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Page list (tree) and the create/edit form.
 * Renders: resources/views/admin/pages/index.blade.php and admin/pages/form.blade.php.
 * Needs the pages.manage permission (route middleware). A page's modules are arranged on a separate screen (next step of M4).
 */
class PageAdminController extends Controller
{
    /** Copy: the copy (always a draft) lands at the chosen place; modules stay shared unless "clone modules" is ticked. */
    public function copy(Request $request, Page $page, PageCopier $copier): RedirectResponse
    {
        [$target, $mode] = $this->destination($request);
        try {
            $copy = $copier->copy($page, $target, $mode, $request->boolean('clone_modules'));
        } catch (\InvalidArgumentException) {
            return back()->withErrors(['transfer' => 'کپی در این جایگاه ممکن نیست.']);
        }

        return redirect()->route('admin.pages.edit', $copy)->with('status', 'کپی ساخته شد (پیش‌نویس).');
    }

    /** One-click copy right after the original: a draft with its own modules (so editing one never changes the other). */
    public function duplicate(Page $page, PageCopier $copier): RedirectResponse
    {
        return redirect()->route('admin.pages.edit', $copier->copy($page, $page, 'after', true))->with('status', 'کپی ساخته شد (پیش‌نویس).');
    }

    /** Move: refused when the target is the page itself or one of its sub-pages. */
    public function move(Request $request, Page $page): RedirectResponse
    {
        [$target, $mode] = $this->destination($request);
        try {
            $page->moveTo($target, $mode);
        } catch (\InvalidArgumentException) {
            return back()->withErrors(['transfer' => 'صفحه را نمی‌توان زیر خودش یا زیرمجموعه‌اش گذاشت.']);
        }

        return back()->with('status', 'صفحه جابه‌جا شد.');
    }

    /** @return array{0: ?Page, 1: string} the chosen target page (null = top level) and inside/before/after it */
    private function destination(Request $request): array
    {
        $data = $request->validate(['target_id' => ['nullable', 'integer', 'exists:pages,id'], 'mode' => ['required', Rule::in(['inside', 'before', 'after'])]]);
        $target = empty($data['target_id']) ? null : Page::findOrFail($data['target_id']);

        return [$target, $target === null ? 'inside' : $data['mode']];
    }

    /** All pages as [Page, depth] rows in tree order. */
    public function create(): View
    {
        return $this->form(new Page(['language' => Site::query()->whereKey(Site::defaultId())->value('default_language'), 'status' => 'published']));
    }

    public function edit(Page $page): View
    {
        return $this->form($page);
    }

    public function store(Request $request): RedirectResponse
    {
        $page = $this->save($request, new Page);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'صفحه ساخته شد.');
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $this->save($request, $page);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'ذخیره شد.');
    }

    /** Moves the page to the trash (restorable). Refused, with the reason, for the home page and for a page that has sub-pages. */
    public function destroy(Page $page): RedirectResponse
    {
        $children = Page::where('parent_id', $page->id)->orderBy('position')->get();
        if ($page->is_home) {
            return back()->withErrors(['delete' => 'صفحهٔ اصلی حذف نمی‌شود؛ ابتدا صفحهٔ اصلی دیگری انتخاب کنید.']);
        }
        if ($children->isNotEmpty()) {
            return back()->withErrors(['delete' => 'این صفحه زیرصفحه دارد و حذف نمی‌شود: '.$children->map(fn ($c) => $c->title ?: $c->name)->implode('، ').'. ابتدا آن‌ها را جابه‌جا یا حذف کنید.']);
        }
        $page->delete();

        return redirect()->route('admin.dashboard')->with('status', 'صفحه به زباله‌دان رفت.');
    }

    /** Writes an old version back; that creates a NEW version. Refused when the old slug now belongs to another page. */
    public function restore(Page $page, int $version): RedirectResponse
    {
        try {
            $page->restoreRevision($version);
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('admin.pages.edit', $page)->withInput(\App\Admin\RevisionList::formInput($page, $version))->withErrors(['slug' => "برای بازگرداندن نسخهٔ {$version}، نشانی (slug) را تغییر دهید: نشانی قدیمی اکنون برای صفحه دیگری است. فرم با اطلاعات آن نسخه پر شده؛ اصلاح و ذخیره کنید."]);
        }

        return redirect()->route('admin.pages.edit', $page)->with('status', "نسخهٔ {$version} بازگردانده شد (یک نسخهٔ جدید ساخته شد).");
    }

    private function form(Page $page): View
    {
        return view('admin.pages.form', [
            'revisions' => $page->exists ? RevisionList::for($page) : [],
            'page' => $page,
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(),
            'templates' => Template::query()->orderBy('title')->get(['id', 'title']),
            // The parent choices: every page except this one (a move into its own subtree is refused on save).
            'categoryOptions' => CategoryOptions::leaves(),
            'categoryIds' => $page->exists ? $page->categories()->pluck('categories.id')->all() : [],
            'headRows' => TemplateHead::toRows($this->isSuper() ? $page->head_items : array_values(array_filter($page->head_items ?? [], fn ($i) => ! $this->isCode($i)))),
            'headTags' => TemplateHead::tags(! $this->isSuper()),
            'keywords' => $page->exists ? $page->keywords()->pluck('word')->implode(', ') : '',
            'parents' => collect(Page::flatTree())->reject(fn ($row) => $row[0]->id === $page->id),
            'siblings' => Siblings::pages(),
        ]);
    }

    private function isSuper(): bool
    {
        return Auth::user()->isSuperAdmin();
    }

    private function isCode(array $item): bool
    {
        return in_array($item['tag'], ['style', 'script'], true);
    }

    /** Validates and writes the page, its place in the tree and the home flag in ONE transaction. */
    private function save(Request $request, Page $page): Page
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'language' => ['required', Rule::exists('locales', 'code')->where('site_id', Site::defaultId())],
            'slug' => ['nullable', 'string', 'max:160', Rule::unique('pages', 'slug')->where(fn ($q) => $q->where('site_id', Site::defaultId())->where('language', $request->input('language')))->ignore($page->id)],
            'template_id' => ['nullable', 'integer', 'exists:templates,id'], // none = the raw layout
            'status' => ['required', Rule::in(['draft', 'published', 'scheduled', 'archived'])],
            'parent_id' => ['nullable', 'integer', 'exists:pages,id'],
            'content' => ['nullable', 'string'],
            'is_home' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'fonts' => ['nullable', 'array'],
            'fonts.*' => ['string', Rule::in(Site::query()->find(Site::defaultId())?->fontFamilies() ?? [])],
            'head_items' => ['nullable', 'array', 'max:30'],
            'head_items.*' => ['array'],
        ]);
        try {
            // Only the super admin may write page-level style/script; for anyone else the existing ones are kept untouched.
            $data['head_items'] = TemplateHead::fromRows($data['head_items'] ?? [], pageLevel: ! $this->isSuper());
            $this->isSuper() || $data['head_items'] = [...$data['head_items'], ...array_filter($page->head_items ?? [], fn ($i) => $this->isCode($i))];
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['head_items' => $e->getMessage()]);
        }
        $data += ['slug' => null, 'parent_id' => null, 'is_home' => false, 'categories' => [], 'keywords' => null, 'title' => null, 'fonts' => []]; // a browser omits empty/unchecked fields
        $data['slug'] = Slug::make($data['slug'] ?: ($data['title'] ?: $data['name']));
        $isNew = ! $page->exists;
        // A page that gets another template: say which parts would become «ناپیدا» and what to do with the modules a json template lists.
        $newTemplate = ($data['template_id'] ?? null) ? Template::findOrFail($data['template_id']) : null;
        $changed = $newTemplate && ($isNew || (int) $page->template_id !== $newTemplate->id);
        if ($changed && ! $isNew && ! $request->boolean('template_ok')) {
            $hidden = $page->placements()->pluck('part_key')->unique()->reject(fn ($k) => in_array($k, $newTemplate->parts ?? [], true))->values()->all();
            $modules = TemplateLayout::modules($newTemplate->layout ?? []) !== [];
            ($hidden || $modules) && throw new HttpResponseException(back()->withInput()->with('template_ask', ['hidden' => $hidden, 'modules' => $modules]));
        }

        return DB::transaction(function () use ($data, $page, $isNew, $newTemplate, $changed, $request): Page {
            if ($isNew && ! $newTemplate) { // every page has a template of its own, named like it
                $newTemplate = Template::starterFor($data['title'] ?: $data['name'], $data['name'], $page->site_id ?? Site::defaultId());
                $data['template_id'] = $newTemplate->id;
                $changed = true;
            }
            $page->fill(Arr::except($data, ['parent_id', 'is_home', 'categories', 'keywords']) + ['updated_by' => Auth::id()] + ($isNew ? ['created_by' => Auth::id()] : []))->save();
            $changed && app(TemplateModules::class)->apply($newTemplate, $page, $request->input('module_mode', 'keep'));

            $parent = $data['parent_id'] ? Page::findOrFail($data['parent_id']) : null;
            if ($isNew || $page->parent_id !== ($parent?->id)) {
                try {
                    $page->moveTo($parent, 'inside');
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['parent_id' => 'این صفحه را نمی‌توان زیر خودش یا زیرمجموعه‌اش گذاشت.']);
                }
            }
            ! empty($data['is_home']) && $page->makeHome();

            try {
                $page->syncCategories($data['categories']);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
            }
            $page->syncKeywords(preg_split('/[,،\n]+/u', (string) $data['keywords']) ?: []);

            return $page;
        });
    }

    /**
     * Depth-first walk of the tree into a flat list of [page, depth].
     * shortcut: a corrupt cycle cannot loop forever because every page is visited once (groupBy), but cap the depth anyway.
     *
     * @return list<array{0: Page, 1: int}>
     */
}
