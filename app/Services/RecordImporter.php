<?php

namespace App\Services;

use App\Models\{MediaAsset, Module, Record, Site};
use App\Rendering\ModuleData;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Auth, DB, Storage, Validator};
use Illuminate\Validation\Rule;
use ZipArchive;

/**
 * Quick data entry: one JSON of records (+ one zip with the files they name) goes into a module in one go.
 * Same rules as the record form: the text is sanitised by the Record model, files pass MediaStore (real type, size, pixels),
 * the records land in the module's categories and in the page's language.
 *
 * ALL checks run before anything is written, and the writing is all-or-nothing (a failure removes the files it stored).
 * The zip is never extracted to disk by name: entries are read as streams, flat names only, so Zip Slip and symlinks have no way in.
 *
 * Called by: Admin\RecordImportController.  Sample shown in the layout screen: sample().
 */
final class RecordImporter
{
    public const MAX_RECORDS = 200;

    public const MAX_JSON = 2_097_152;

    public const MAX_ZIP = 209_715_200; // zip size and the sum of its files: 200 MB

    public const MAX_ENTRIES = 300;

    private const FIELDS = ['title', 'name', 'summary', 'content', 'url', 'link_mode', 'icon', 'date', 'status', 'keywords', 'images', 'featured', 'files'];

    private const FILE_NAME = '/^[\p{L}\p{N}][\p{L}\p{N} ._()\-]{0,150}$/u';

    /**
     * @return array{count: int, warnings: list<string>}
     *
     * @throws ImportException with every problem that makes the import unsafe or the JSON wrong.
     *   A file the JSON names but the zip lacks is NOT an error: the record is made without it and a warning says so.
     *   A file in the zip that no record names is NOT stored: it is dropped with a warning.
     */
    public function import(Module $module, string $language, string $json, ?UploadedFile $zip): array
    {
        $records = $this->records($json, $module->type_key);
        $names = $this->mediaNames($records);
        [$entries, $warnings] = $this->zipEntries($zip, $names);

        $created = [];
        $stored = [];
        try {
            // ONE transaction: every record, keyword, category link, attachment and media row commits together or not at all.
            // Files are not transactional, so every stored path is remembered and removed again on ANY failure (including a failed commit).
            $count = DB::transaction(function () use ($module, $language, $records, $zip, $entries, &$created, &$stored): int {
                $categories = $module->categories()->pluck('categories.id')->all();
                $site = Site::defaultId();
                $archive = $zip ? $this->open($zip) : null;
                foreach ($records as $i => $r) {
                    $assets = [];
                    foreach (array_filter(array_unique([...($r['images'] ?? []), ...($r['files'] ?? [])]), fn ($n) => isset($entries[$n])) as $name) { // a missing file is skipped (warned about before)
                        $assets[$name] = $stored[$name] ??= $this->store($archive, $entries[$name], $name, $r['title'] ?? $r['name'], $language, $i + 1, $created);
                    }
                    $record = new Record([
                        'site_id' => $site, 'type' => $module->type_key, 'language' => $language,
                        'title' => $r['title'] ?? null, 'name' => $r['name'], 'summary' => $r['summary'] ?? null, 'content' => $r['content'] ?? null,
                        'url' => $r['url'] ?? null, 'link_mode' => $r['link_mode'], 'icon' => $r['icon'] ?? null,
                        'status' => $r['status'], 'created_by' => Auth::id(), 'updated_by' => Auth::id(),
                    ]);
                    isset($r['date']) && $record->record_date = $r['date'];
                    $record->save();
                    $record->syncCategories($categories);
                    $record->syncKeywords($r['keywords'] ?? []);
                    $record->syncAttachments(array_values(array_map(fn ($a) => $a->id, $assets)), isset($r['featured'], $assets[$r['featured']]) ? $assets[$r['featured']]->id : null);
                }
                $archive?->close();

                return count($records);
            });

            return ['count' => $count, 'warnings' => $warnings];
        } catch (\Throwable $e) {
            foreach ($created as $asset) { // the rows rolled back; the files must not stay behind
                Storage::disk(config('cms.media.disk'))->delete($asset);
            }
            throw $e instanceof \InvalidArgumentException ? new ImportException([$e->getMessage()]) : $e;
        }
    }

    /** A complete sample for the module type: every field, three records (a news item with images, a plain one, a minimal one). */
    public static function sample(string $type): array
    {
        $full = [
            'title' => 'عنوان رکورد', 'name' => 'نام داخلی رکورد', 'summary' => 'خلاصهٔ کوتاه رکورد', 'content' => '<p>متن کامل رکورد با <strong>HTML ساده</strong>.</p>',
            'url' => $type === 'link' ? 'https://example.com' : null, 'link_mode' => $type === 'link' ? 'external' : 'detail', 'icon' => 'newspaper',
            'date' => '2026-12-26T10:30', 'status' => 'published', 'keywords' => ['نمایشگاه', 'ساختمان'],
            'images' => ['cover.jpg', 'gallery-1.jpg'], 'featured' => 'cover.jpg', 'files' => ['catalog.pdf'],
        ];
        $plain = ['title' => 'رکورد دوم', 'name' => 'second', 'summary' => 'فقط متن', 'url' => $type === 'link' ? 'https://example.org' : null, 'date' => '2026-12-27', 'status' => 'draft', 'keywords' => ['خبر']];
        $min = ['name' => 'رکورد حداقلی', 'url' => $type === 'link' ? 'https://example.net' : null];

        return ['records' => array_map(fn ($r) => array_filter($r, fn ($v) => $v !== null), [$full, $plain, $min])];
    }

    /** @return list<array<string, mixed>> the records, checked and with defaults filled in */
    private function records(string $json, string $type): array
    {
        strlen($json) > self::MAX_JSON && throw new ImportException(['JSON بیش از '.(self::MAX_JSON / 1048576).' مگابایت است؛ آن را به چند بخش تقسیم کنید.']);
        try {
            $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ImportException(['JSON معتبر نیست: '.$e->getMessage()]);
        }
        if (! is_array($data) || array_keys($data) !== ['records'] || ! is_array($data['records']) || ! array_is_list($data['records']) || $data['records'] === []) {
            throw new ImportException(['ساختار باید {"records": [ … ]} با دست‌کم یک رکورد باشد.']);
        }
        count($data['records']) > self::MAX_RECORDS && throw new ImportException(['حداکثر '.self::MAX_RECORDS.' رکورد در هر بار.']);

        $errors = [];
        $out = [];
        foreach ($data['records'] as $i => $r) {
            $n = $i + 1;
            if (! is_array($r) || array_is_list($r)) {
                $errors[] = "رکورد {$n}: باید یک شیء باشد.";
                continue;
            }
            if ($unknown = array_diff(array_keys($r), self::FIELDS)) {
                $errors[] = "رکورد {$n}: فیلد ناشناخته: ".implode('، ', $unknown).' (مجاز: '.implode(', ', self::FIELDS).')';
                continue;
            }
            $r['name'] = $r['name'] ?? $r['title'] ?? null; // one of them is enough
            $v = Validator::make($r, [
                'name' => ['required', 'string', 'max:160'], 'title' => ['nullable', 'string', 'max:255'],
                'summary' => ['nullable', 'string', 'max:5000'], 'content' => ['nullable', 'string'], 'icon' => ['nullable', 'string', 'max:100'],
                'link_mode' => ['nullable', Rule::in($type === 'link' ? ['external'] : ['detail', 'external'])],
                'url' => ['nullable', 'string', 'max:2048', fn ($a, $v, $fail) => ModuleData::safeUrl($v) === null && $fail('url باید با http://، https://، mailto:، tel:، / یا # شروع شود.'), Rule::requiredIf($type === 'link' || ($r['link_mode'] ?? null) === 'external')],
                'date' => ['nullable', 'string'],
                'status' => ['nullable', Rule::in(['draft', 'published'])],
                'keywords' => ['nullable', 'array', 'max:20'], 'keywords.*' => ['string', 'max:60'],
                'images' => ['nullable', 'array', 'max:50'], 'images.*' => ['string', 'regex:'.self::FILE_NAME],
                'files' => ['nullable', 'array', 'max:50'], 'files.*' => ['string', 'regex:'.self::FILE_NAME],
                'featured' => ['nullable', 'string', Rule::in(is_array($r['images'] ?? null) ? $r['images'] : [])],
            ], ['featured.in' => 'featured باید یکی از نام‌های images باشد.', 'images.*.regex' => 'نام فایل در images نامعتبر است (نام ساده بدون پوشه، با پسوند).', 'files.*.regex' => 'نام فایل در files نامعتبر است (نام ساده بدون پوشه، با پسوند).'], ['name' => 'name', 'url' => 'url']);
            foreach ($v->errors()->all() as $m) {
                $errors[] = "رکورد {$n}: {$m}";
            }
            $r['date'] = $this->date($r['date'] ?? null, $n, $errors);
            $r['status'] ??= 'published';
            $r['link_mode'] = $type === 'link' ? 'external' : ($r['link_mode'] ?? 'detail');
            $out[] = $r;
        }
        $errors && throw new ImportException($errors);

        return $out;
    }

    /** "2026-12-26T10:30" or "2026-12-26", read in the display timezone; stored as UTC. */
    private function date(mixed $value, int $n, array &$errors): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        foreach (['Y-m-d\TH:i', 'Y-m-d'] as $format) {
            try { // Carbon throws on a value that does not fit the format
                $d = is_string($value) ? CarbonImmutable::createFromFormat('!'.$format, $value, config('cms.display_timezone')) : false;
            } catch (\Carbon\Exceptions\InvalidFormatException) {
                continue;
            }
            if ($d && $d->format($format) === $value) {
                return $d->utc();
            }
        }
        $errors[] = "رکورد {$n}: date باید به شکل 2026-12-26T10:30 یا 2026-12-26 باشد.";

        return null;
    }

    /** @return list<string> every file name the records use */
    private function mediaNames(array $records): array
    {
        return array_values(array_unique(array_merge(...array_map(fn ($r) => [...($r['images'] ?? []), ...($r['files'] ?? [])], $records))));
    }

    /**
     * Safety checks on EVERY entry of the zip (errors), then the match with the names the JSON uses (warnings only).
     * @return array{0: array<string, int>, 1: list<string>} [name => entry index of the files to store, warnings]
     */
    private function zipEntries(?UploadedFile $zip, array $names): array
    {
        if ($zip === null) {
            return [[], $names ? ['فایل zip پیوست نشده؛ رکوردها بدون این فایل‌ها ساخته شدند: '.implode('، ', $names)] : []];
        }
        $zip->getSize() > self::MAX_ZIP && throw new ImportException(['فایل zip بیش از '.(self::MAX_ZIP / 1048576).' مگابایت است.']);
        $archive = $this->open($zip);
        $archive->numFiles > self::MAX_ENTRIES && throw new ImportException(['zip بیش از '.self::MAX_ENTRIES.' فایل دارد.']);

        $errors = [];
        $found = [];
        $total = 0;
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $s = $archive->statIndex($i);
            $name = (string) $s['name'];
            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                continue; // folder entries and Finder leftovers
            }
            if (str_contains($name, '/') || str_contains($name, '\\')) {
                $errors[] = "«{$name}»: همهٔ فایل‌ها باید مستقیم در ریشهٔ zip باشند (بدون پوشه).";
                continue;
            }
            $archive->getExternalAttributesIndex($i, $os, $attr);
            if ($os === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                $errors[] = "«{$name}»: لینک نمادین (symlink) مجاز نیست.";
                continue;
            }
            if (($s['encryption_method'] ?? 0) !== 0) {
                $errors[] = "«{$name}»: فایل رمزدار مجاز نیست.";
                continue;
            }
            $total += $s['size'];
            $s['size'] > config('cms.media.max_kb') * 1024 && $errors[] = "«{$name}»: بزرگ‌تر از حد مجاز فایل ({$this->mb(config('cms.media.max_kb') * 1024)} مگابایت) است.";
            $found[$name] = $i;
        }
        $total > self::MAX_ZIP && $errors[] = 'مجموع حجم فایل‌های zip بیش از حد مجاز است.';
        $archive->close();

        $errors && throw new ImportException($errors);

        $missing = array_diff($names, array_keys($found));
        $extra = array_diff(array_keys($found), $names);
        $warnings = [];
        $missing && $warnings[] = 'در zip نبود؛ رکوردها بدون این فایل‌ها ساخته شدند: '.implode('، ', $missing);
        $extra && $warnings[] = 'در JSON نیامده بود؛ ذخیره نشد و دور ریخته شد: '.implode('، ', $extra);

        return [array_diff_key($found, array_flip($extra)), $warnings];
    }

    private function mb(int $bytes): string
    {
        return (string) round($bytes / 1048576, 1);
    }

    private function open(UploadedFile $zip): ZipArchive
    {
        $archive = new ZipArchive;
        $archive->open($zip->getRealPath(), ZipArchive::RDONLY) === true || throw new ImportException(['فایل zip خوانده نشد (خراب یا نامعتبر است).']);

        return $archive;
    }

    /** Reads one entry as a stream (never longer than the limit, whatever the zip claims) and hands it to MediaStore. */
    private function store(ZipArchive $archive, int $index, string $name, string $title, string $language, int $n, array &$created): MediaAsset
    {
        $limit = config('cms.media.max_kb') * 1024;
        $in = $archive->getStream($archive->getNameIndex($index)) ?: throw new \InvalidArgumentException("«{$name}»: خوانده نشد.");
        $tmp = tempnam(sys_get_temp_dir(), 'imp');
        $out = fopen($tmp, 'wb');
        $size = 0;
        while (! feof($in) && ($chunk = fread($in, 65536)) !== false) {
            $size += strlen($chunk);
            if ($size > $limit) {
                fclose($out);
                @unlink($tmp);
                throw new \InvalidArgumentException("«{$name}»: بزرگ‌تر از حد مجاز است.");
            }
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);
        try {
            $asset = MediaStore::store(new UploadedFile($tmp, $name, null, null, true), [
                'title' => mb_substr($title, 0, 255), 'alt' => mb_substr($title, 0, 255), 'name' => mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 160) ?: 'file',
                'language' => $language, 'created_by' => Auth::id(), 'updated_by' => Auth::id(),
            ]);
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException("رکورد {$n}، فایل «{$name}»: ".$e->getMessage());
        } finally {
            @unlink($tmp);
        }
        $created[] = $asset->path;

        return $asset;
    }
}
