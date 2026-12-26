<?php

namespace App\Http\Controllers\Admin;

use App\Admin\{CategoryOptions, ListFilter, RevisionList, Siblings};
use App\Enums\Status;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Http\Controllers\Controller;
use App\Modules\ModuleRegistry;
use App\Models\{Locale, MediaAsset, Record, Site};
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Records of ONE type (news, link, contact, richtext: the keys of ModuleRegistry; any other key is a 404): list, create, edit, delete.
 * Each type has its own menu entry; the type is fixed when the record is created.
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
        return $this->form($this->type($type), new Record(['language' => Site::query()->whereKey(Site::defaultId())->value('default_language'), 'status' => Status::Published]));
    }

    public function edit(Record $record): View
    {
        return $this->form($record->type, $record);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $record = $this->save($request, $this->type($type), new Record);

        // A fresh, empty form (published by default) so the next record can be typed straight away.
        return redirect()->route('admin.records.create', $type)->with('status', 'رکورد «'.($record->title ?: $record->name).'» ساخته شد.')->with('created', route('admin.records.edit', $record));
    }

    public function update(Request $request, Record $record): RedirectResponse
    {
        $this->save($request, $record->type, $record);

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

    private function form(string $type, Record $record): View
    {
        $tz = config('cms.display_timezone');

        return view('admin.records.form', [
            'revisions' => $record->exists ? RevisionList::for($record) : [],
            'type' => $type,
            'label' => ModuleRegistry::get($type)->label,
            'record' => $record,
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(),
            'categoryOptions' => CategoryOptions::leaves(),
            'siblings' => Siblings::records($type),
            // The attached files in their saved order (the library to add from is loaded by the browser from admin.media.picker).
            'attached' => $record->exists ? $record->attachments->map(fn (MediaAsset $m) => ['id' => $m->id, 'name' => $m->title ?: $m->name, 'kind' => $m->kind, 'thumb' => $m->kind === 'image' ? $m->controllerUrl().'?w=200&h=200' : null, 'visible' => (bool) $m->pivot->is_visible])->all() : [],
            'featuredId' => $record->exists ? $record->attachments()->wherePivot('is_featured', true)->value('media_assets.id') : null,
            'categoryIds' => $record->exists ? $record->categories()->pluck('categories.id')->all() : array_map('intval', (array) request()->query('categories', [])), // a new record opened from a module's "+" starts in that module's categories
            'keywords' => $record->exists ? $record->keywords()->pluck('word')->implode(', ') : '',
            'recordDate' => $record->record_date?->setTimezone($tz)->format(self::FIELD_FORMAT),
            'publishAt' => $record->publish_at?->setTimezone($tz)->format(self::FIELD_FORMAT),
        ]);
    }

    /** One-click independent copy: same content, categories, keywords and files (visibility and featured kept); a draft with its own URL. */
    public function duplicate(Record $record): RedirectResponse
    {
        $copy = DB::transaction(function () use ($record): Record {
            $copy = $record->replicate(['slug', 'status', 'publish_at', 'created_by', 'updated_by']);
            $copy->fill(['title' => $record->title ? $record->title.' (کپی)' : null, 'name' => $record->name.' (کپی)', 'status' => 'draft', 'created_by' => Auth::id(), 'updated_by' => Auth::id()])->save();
            $copy->syncCategories($record->categories()->pluck('categories.id')->all());
            $copy->syncKeywords($record->keywords()->pluck('word')->all());
            $copy->attachments()->sync($record->attachments->mapWithKeys(fn (MediaAsset $m) => [$m->id => ['position' => $m->pivot->position, 'is_featured' => $m->pivot->is_featured, 'is_visible' => $m->pivot->is_visible]])->all());

            return $copy;
        });

        return redirect()->route('admin.records.edit', $copy)->with('status', 'کپی ساخته شد (پیش‌نویس).');
    }

    /** Validates and writes the record, its categories and keywords in ONE transaction. */
    private function save(Request $request, string $type, Record $record): Record
    {
        $site = Site::defaultId();
        $data = $request->validate([
            'language' => ['required', Rule::exists('locales', 'code')->where('site_id', $site)],
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:160', Rule::unique('records', 'slug')->where(fn ($q) => $q->where('site_id', $site)->where('language', $request->input('language')))->ignore($record->id)],
            'summary' => ['nullable', 'string', 'max:5000'],
            'content' => ['nullable', 'string'],
            'url' => ['nullable', 'string', 'max:2048', Rule::requiredIf($type === 'link' || $request->input('link_mode') === 'external')],
            'link_mode' => [$type === 'link' ? 'nullable' : 'required', Rule::in(['detail', 'external'])],
            'icon' => ['nullable', 'string', 'max:100'],
            'record_date' => ['nullable', 'date_format:'.self::FIELD_FORMAT],
            'status' => ['required', Rule::in(['draft', 'published', 'scheduled', 'archived'])],
            'publish_at' => ['nullable', 'date_format:'.self::FIELD_FORMAT],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['integer', 'exists:media_assets,id'],
            'visible' => ['nullable', 'array'], // the files the views may show; the other attachments stay hidden
            'visible.*' => ['integer'],
            'featured_id' => ['nullable', 'integer'],
        ]);
        $data += ['title' => null, 'slug' => null, 'summary' => null, 'content' => null, 'url' => null, 'icon' => null, 'record_date' => null, 'publish_at' => null, 'categories' => [], 'keywords' => null, 'attachments' => [], 'visible' => [], 'featured_id' => null, 'link_mode' => 'detail'];

        $tz = config('cms.display_timezone');
        foreach (['record_date', 'publish_at'] as $field) {
            $data[$field] = $data[$field] ? CarbonImmutable::createFromFormat(self::FIELD_FORMAT, $data[$field], $tz)->utc() : null;
        }
        $type === 'link' && $data['link_mode'] = 'external'; // a link goes to its address, it has no page of its own
        $isNew = ! $record->exists;
        $data['slug'] ?: $data['slug'] = $record->slug; // empty on edit keeps the published URL; on create the model makes one

        return DB::transaction(function () use ($data, $record, $type, $isNew): Record {
            $record->fill(collect($data)->except(['categories', 'keywords', 'record_date', 'attachments', 'visible', 'featured_id'])->all() + ['type' => $type, 'updated_by' => Auth::id()] + ($isNew ? ['created_by' => Auth::id()] : []));
            $data['record_date'] !== null && $record->record_date = $data['record_date']; // empty = keep (the model sets "now" for a new record)
            $record->save();

            try {
                $record->syncCategories($data['categories']);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
            }
            $record->syncKeywords(preg_split('/[,،\n]+/u', (string) $data['keywords']) ?: []);

            try {
                $record->syncAttachments($data['attachments'], $data['featured_id'] ? (int) $data['featured_id'] : null, array_diff($data['attachments'], $data['visible']));
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['featured_id' => 'تصویر شاخص باید یکی از تصویرهای پیوست‌شده باشد.']);
            }

            return $record;
        });
    }
}
