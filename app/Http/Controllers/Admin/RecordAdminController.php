<?php

namespace App\Http\Controllers\Admin;

use App\Admin\CategoryOptions;
use App\Http\Controllers\Controller;
use App\Models\{Collection, Locale, Record, Site};
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Records of one collection: list, create, edit, delete.
 * Renders: resources/views/admin/records/index.blade.php and form.blade.php. Needs records.manage.
 * Dates: the form shows and takes the DISPLAY timezone (config cms.display_timezone); the database stores UTC.
 * The slug is made by the model on create (title, else name; a taken one gets -id) and may be edited afterwards.
 * shortcut: attachments (media) and translations are not in this form yet; they come with the media screen.
 */
class RecordAdminController extends Controller
{
    private const FIELD_FORMAT = 'Y-m-d\TH:i';

    public function index(Collection $collection): View
    {
        return view('admin.records.index', ['collection' => $collection, 'records' => $collection->records()->orderByDesc('record_date')->orderByDesc('id')->paginate(30)]);
    }

    public function create(Collection $collection): View
    {
        return $this->form($collection, new Record(['language' => Site::query()->whereKey(Site::defaultId())->value('default_language')]));
    }

    public function edit(Record $record): View
    {
        return $this->form($record->collection, $record);
    }

    public function store(Request $request, Collection $collection): RedirectResponse
    {
        $record = $this->save($request, $collection, new Record);

        return redirect()->route('admin.records.edit', $record)->with('status', 'رکورد ساخته شد.');
    }

    public function update(Request $request, Record $record): RedirectResponse
    {
        $this->save($request, $record->collection, $record);

        return redirect()->route('admin.records.edit', $record)->with('status', 'ذخیره شد.');
    }

    public function destroy(Record $record): RedirectResponse
    {
        $collection = $record->collection_id;
        $record->delete();

        return redirect()->route('admin.records', $collection)->with('status', 'رکورد حذف شد.');
    }

    private function form(Collection $collection, Record $record): View
    {
        $tz = config('cms.display_timezone');

        return view('admin.records.form', [
            'collection' => $collection,
            'record' => $record,
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(),
            'categoryOptions' => CategoryOptions::leaves($collection->id),
            'categoryIds' => $record->exists ? $record->categories()->pluck('categories.id')->all() : [],
            'keywords' => $record->exists ? $record->keywords()->pluck('word')->implode(', ') : '',
            'recordDate' => $record->record_date?->setTimezone($tz)->format(self::FIELD_FORMAT),
            'publishAt' => $record->publish_at?->setTimezone($tz)->format(self::FIELD_FORMAT),
        ]);
    }

    /** Validates and writes the record, its categories and keywords in ONE transaction. */
    private function save(Request $request, Collection $collection, Record $record): Record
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
            'status' => ['required', Rule::in(['draft', 'published', 'scheduled', 'archived', 'trash'])],
            'publish_at' => ['nullable', 'date_format:'.self::FIELD_FORMAT],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'keywords' => ['nullable', 'string', 'max:1000'],
        ]);
        $data += ['title' => null, 'slug' => null, 'summary' => null, 'content' => null, 'url' => null, 'icon' => null, 'record_date' => null, 'publish_at' => null, 'categories' => [], 'keywords' => null];

        $tz = config('cms.display_timezone');
        foreach (['record_date', 'publish_at'] as $field) {
            $data[$field] = $data[$field] ? CarbonImmutable::createFromFormat(self::FIELD_FORMAT, $data[$field], $tz)->utc() : null;
        }
        $isNew = ! $record->exists;
        $data['slug'] ?: $data['slug'] = $record->slug; // empty on edit keeps the published URL; on create the model makes one

        return DB::transaction(function () use ($data, $record, $collection, $isNew): Record {
            $record->fill(collect($data)->except(['categories', 'keywords', 'record_date'])->all() + ['collection_id' => $collection->id, 'updated_by' => Auth::id()] + ($isNew ? ['created_by' => Auth::id()] : []));
            $data['record_date'] !== null && $record->record_date = $data['record_date']; // empty = keep (the model sets "now" for a new record)
            $record->save();

            try {
                $record->syncCategories($data['categories']);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['categories' => 'فقط دسته‌های انتهایی (برگ) قابل انتخاب‌اند.']);
            }
            $record->syncKeywords(preg_split('/[,،\n]+/u', (string) $data['keywords']) ?: []);

            return $record;
        });
    }
}
