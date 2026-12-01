<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{CategoryOptions, ListFilter, RevisionList};
use Illuminate\Database\UniqueConstraintViolationException;
use App\Http\Controllers\Controller;
use App\Models\{Locale, MediaAsset, Record, Site};
use App\Support\TemplateHead;
use App\Modules\ModuleRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Records of ONE type (news, link, contact, richtext: the keys of ModuleRegistry; any other key is a 404): list, create, edit, delete.
 * Each type has its own menu entry; the type is fixed when the record is created. A module shows all records of its type (narrowed by its categories, if any).
 * Renders: resources/views/admin/records/index.blade.php and form.blade.php. Needs records.manage.
 * Dates: the form shows and takes the DISPLAY timezone (config cms.display_timezone); the database stores UTC.
 * The slug is made by the model on create (title, else name; a taken one gets -id) and may be edited afterwards.
 * shortcut: attachments (media) and translations are not in this form yet; they come with the media screen.
 */
class RecordAdminController extends Controller
{
    private const FIELD_FORMAT = 'Y-m-d\TH:i';

    public function index(Request $request, string $type): View
    {
        $query = ListFilter::apply(Record::where('type', $this->type($type)), $request, ['name', 'title', 'slug'], ['status' => ['draft', 'published', 'scheduled', 'archived'], 'language' => Locale::where('site_id', Site::defaultId())->pluck('code')->all()], ['record_date', 'id', 'name', 'title']);

        return view('admin.records.index', ['type' => $type, 'label' => ModuleRegistry::get($type)->label, 'records' => $query->paginate(30)->withQueryString(), 'locales' => Locale::where('site_id', Site::defaultId())->orderBy('code')->pluck('name', 'code')]);
    }

    public function create(string $type): View
    {
        return $this->form(new Record(['type' => $this->type($type), 'language' => Site::query()->whereKey(Site::defaultId())->value('default_language')]));
    }

    public function edit(Record $record): View
    {
        return $this->form($record);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $record = $this->save($request, new Record, $this->type($type));

        return redirect()->route('admin.records.edit', $record)->with('status', 'رکورد ساخته شد.');
    }

    public function update(Request $request, Record $record): RedirectResponse
    {
        $this->save($request, $record, $record->type);

        return redirect()->route('admin.records.edit', $record)->with('status', 'ذخیره شد.');
    }

    /** Writes an old version back; that creates a NEW version. Refused when the old slug now belongs to another record. */
    public function restore(Record $record, int $version): RedirectResponse
    {
        try {
            $record->restoreRevision($version);
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('admin.records.edit', $record)->withInput(\App\Admin\RevisionList::formInput($record, $version))->withErrors(['slug' => "برای بازگرداندن نسخهٔ {$version}، نشانی (slug) را تغییر دهید: نشانی قدیمی اکنون برای رکورد دیگری است. فرم با اطلاعات آن نسخه پر شده؛ اصلاح و ذخیره کنید."]);
        }

        return redirect()->route('admin.records.edit', $record)->with('status', "نسخهٔ {$version} بازگردانده شد (یک نسخهٔ جدید ساخته شد).");
    }

    public function destroy(Record $record): RedirectResponse
    {
        $type = $record->type;
        $record->delete();

        return redirect()->route('admin.records', $type)->with('status', 'رکورد به زباله‌دان رفت (قابل بازگردانی).');
    }

    /** 404 for a type that is not in the registry. */
    private function type(string $type): string
    {
        array_key_exists($type, ModuleRegistry::all()) || abort(404);

        return $type;
    }

    private function form(Record $record): View
    {
        $tz = config('cms.display_timezone');

        return view('admin.records.form', [
            'revisions' => $record->exists ? RevisionList::for($record) : [],
            'record' => $record,
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(),
            'label' => ModuleRegistry::get($record->type)->label,
            'categoryOptions' => CategoryOptions::leaves(),
            // shortcut: the 300 newest files are offered; a searchable server-side picker comes when libraries grow.
            'mediaOptions' => MediaAsset::query()->orderByDesc('id')->limit(300)->get(['id', 'name', 'title', 'kind', 'path'])->map(fn ($m) => ['id' => $m->id, 'label' => ($m->title ?: $m->name).' ('.$m->format().')', 'image' => $m->kind === 'image'])->all(),
            'attachmentIds' => $record->exists ? $record->attachments()->pluck('media_assets.id')->all() : [],
            'featuredId' => $record->exists ? $record->attachments()->wherePivot('is_featured', true)->value('media_assets.id') : null,
            'categoryIds' => $record->exists ? $record->categories()->pluck('categories.id')->all() : [],
            'headRows' => TemplateHead::rowsFor($record->head_items, Auth::user()->isSuperAdmin()),
            'headTags' => TemplateHead::tags(! Auth::user()->isSuperAdmin()),
            'keywords' => $record->exists ? $record->keywords()->pluck('word')->implode(', ') : '',
            'recordDate' => $record->record_date?->setTimezone($tz)->format(self::FIELD_FORMAT),
            'publishAt' => $record->publish_at?->setTimezone($tz)->format(self::FIELD_FORMAT),
        ]);
    }

    /** Validates and writes the record, its categories and keywords in ONE transaction. */
    private function save(Request $request, Record $record, string $type): Record
    {
        $site = Site::defaultId();
        $data = $request->validate([
            'language' => ['required', Rule::exists('locales', 'code')->where('site_id', $site)],
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:160', Rule::unique('records', 'slug')->where(fn ($q) => $q->where('site_id', $site)->where('language', $request->input('language')))->ignore($record->id)],
            'summary' => ['nullable', 'string', 'max:5000'],
            'content' => ['nullable', 'string'],
            'url' => ['nullable', 'string', 'max:2048', Rule::requiredIf($request->input('link_mode') === 'external')],
            'link_mode' => ['required', Rule::in(['detail', 'external'])],
            'icon' => ['nullable', 'string', 'max:100'],
            'record_date' => ['nullable', 'date_format:'.self::FIELD_FORMAT],
            'status' => ['required', Rule::in(['draft', 'published', 'scheduled', 'archived'])],
            'publish_at' => ['nullable', 'date_format:'.self::FIELD_FORMAT],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'head_items' => ['nullable', 'array', 'max:30'],
            'head_items.*' => ['array'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['integer', 'exists:media_assets,id'],
            'featured_id' => ['nullable', 'integer'],
        ]);
        try {
            $data['head_items'] = TemplateHead::saveFor($data['head_items'] ?? [], $record->head_items, Auth::user()->isSuperAdmin());
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['head_items' => $e->getMessage()]);
        }
        $data += ['title' => null, 'slug' => null, 'summary' => null, 'content' => null, 'url' => null, 'icon' => null, 'record_date' => null, 'publish_at' => null, 'categories' => [], 'keywords' => null, 'attachments' => [], 'featured_id' => null];

        $tz = config('cms.display_timezone');
        foreach (['record_date', 'publish_at'] as $field) {
            $data[$field] = $data[$field] ? CarbonImmutable::createFromFormat(self::FIELD_FORMAT, $data[$field], $tz)->utc() : null;
        }
        $isNew = ! $record->exists;
        $data['slug'] ?: $data['slug'] = $record->slug; // empty on edit keeps the published URL; on create the model makes one

        return DB::transaction(function () use ($data, $record, $type, $isNew): Record {
            $record->fill(collect($data)->except(['categories', 'keywords', 'record_date', 'attachments', 'featured_id'])->all() + ['type' => $type, 'updated_by' => Auth::id()] + ($isNew ? ['created_by' => Auth::id()] : []));
            $data['record_date'] !== null && $record->record_date = $data['record_date']; // empty = keep (the model sets "now" for a new record)
            $record->save();

            try {
                $record->syncCategories($data['categories']);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
            }
            $record->syncKeywords(preg_split('/[,،\n]+/u', (string) $data['keywords']) ?: []);

            try {
                $record->syncAttachments($data['attachments'], $data['featured_id'] ? (int) $data['featured_id'] : null);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['featured_id' => 'تصویر شاخص باید یکی از تصویرهای پیوست‌شده باشد.']);
            }

            return $record;
        });
    }
}
