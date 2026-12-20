<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Locale, Site};
use App\Services\ThemeZip;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Site settings: the site's name, domain and default language, and the languages of the site (name, direction, calendar,
 * active) with one optional new language per save. A language cannot be deleted (content refers to its code), only deactivated;
 * the default language cannot be deactivated. Permission settings.manage.  Renders: resources/views/admin/settings/edit.blade.php.
 */
class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'site' => Site::findOrFail(Site::defaultId()),
            'locales' => Locale::where('site_id', Site::defaultId())->orderBy('code')->get(),
            'themeFloor' => ThemeZip::FLOOR,
            'phpLimits' => ['upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size'), 'memory_limit' => ini_get('memory_limit'), 'max_execution_time' => ini_get('max_execution_time'), 'zip' => class_exists(\ZipArchive::class)],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $site = Site::findOrFail(Site::defaultId());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'domain' => ['nullable', 'string', 'max:190', Rule::unique('sites', 'domain')->ignore($site->id)],
            'default_language' => ['required', Rule::exists('locales', 'code')->where('site_id', $site->id)],
            'is_active' => ['nullable', 'boolean'],
            'builder_css' => ['nullable', 'boolean'],
            'theme_allowed' => ['nullable', 'string', 'max:600'],
            'theme_blocked' => ['nullable', 'string', 'max:800'],
            'theme_max_zip_mb' => ['nullable', 'integer', 'min:1', 'max:2048'],
            'theme_max_unzipped_mb' => ['nullable', 'integer', 'min:1', 'max:8192'],
            'theme_max_files' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'theme_max_depth' => ['nullable', 'integer', 'min:0', 'max:30'],
            'theme_traversal' => ['nullable', Rule::in(['reject', 'skip'])],
            'script_hosts' => ['nullable', 'string', 'max:600'],
            'confirm_script_hosts' => ['nullable', 'boolean'],
            'locales' => ['nullable', 'array'],
            'locales.*.name' => ['required', 'string', 'max:80'],
            'locales.*.direction' => ['required', Rule::in(['rtl', 'ltr'])],
            'locales.*.calendar' => ['required', Rule::in(['jalali', 'gregorian'])],
            'locales.*.is_active' => ['nullable', 'boolean'],
            'new.code' => ['nullable', 'string', 'regex:/^[a-z]{2,3}$/', Rule::unique('locales', 'code')->where('site_id', $site->id)],
            'new.name' => ['required_with:new.code', 'nullable', 'string', 'max:80'],
            'new.direction' => ['nullable', Rule::in(['rtl', 'ltr'])],
            'new.calendar' => ['nullable', Rule::in(['jalali', 'gregorian'])],
        ]);

        $allowed = ThemeZip::list((string) ($data['theme_allowed'] ?? ''));
        if ($open = array_values(array_intersect($allowed, ThemeZip::FLOOR))) {
            throw ValidationException::withMessages(['theme_allowed' => 'این پسوندها هیچ‌وقت مجاز نمی‌شوند: '.implode('، ', $open).'. از فهرست مجاز بردارید.']);
        }
        // Only what the form sent is changed; an empty allowed list means "the defaults", an empty blocked list stays empty (the hard floor still applies).
        $theme = array_filter(Arr::only($data, ['theme_max_zip_mb', 'theme_max_unzipped_mb', 'theme_max_files', 'theme_max_depth', 'theme_traversal']), fn ($v) => $v !== null);
        array_key_exists('theme_allowed', $data) && $theme['theme_allowed'] = $allowed === [] ? null : implode(' ', $allowed);
        array_key_exists('theme_blocked', $data) && $theme['theme_blocked'] = implode(' ', ThemeZip::list((string) $data['theme_blocked']));

        if (array_key_exists('script_hosts', $data)) {
            $hosts = array_values(array_unique(preg_split('/[\s,]+/', strtolower(trim((string) $data['script_hosts'])), -1, PREG_SPLIT_NO_EMPTY)));
            if ($bad = array_filter($hosts, fn ($h) => preg_match(Site::HOST_RULE, $h) !== 1)) {
                throw ValidationException::withMessages(['script_hosts' => 'فقط نام هاست بنویسید، مثل cdn.example.com یا *.example.com (بدون https و بدون مسیر). نامعتبر: '.implode('، ', $bad)]);
            }
            if (array_diff($hosts, $site->scriptHosts()) !== [] && ! $request->boolean('confirm_script_hosts')) { // a NEW host is a security decision: the form asks first, the server insists
                throw ValidationException::withMessages(['script_hosts' => 'افزودن هاست خارجی باید با تأیید خطر انجام شود.']);
            }
            $theme['script_hosts'] = $hosts === [] ? null : implode(' ', $hosts);
        }

        DB::transaction(function () use ($site, $data, $theme): void {
            $site->update(['name' => $data['name'], 'domain' => $data['domain'] ?? null, 'default_language' => $data['default_language'], 'is_active' => ! empty($data['is_active']), 'builder_css' => ! empty($data['builder_css'])] + $theme);

            foreach (Locale::where('site_id', $site->id)->get() as $locale) {
                $row = $data['locales'][$locale->id] ?? null;
                $row === null || $locale->update([
                    'name' => $row['name'], 'direction' => $row['direction'], 'calendar' => $row['calendar'],
                    'is_default' => $locale->code === $data['default_language'],
                    'is_active' => $locale->code === $data['default_language'] || ! empty($row['is_active']), // the default language stays on
                ]);
            }
            if (! empty($data['new']['code'])) {
                Locale::create(['site_id' => $site->id, 'code' => $data['new']['code'], 'name' => $data['new']['name'], 'direction' => $data['new']['direction'] ?? 'rtl', 'calendar' => $data['new']['calendar'] ?? 'jalali', 'is_default' => false, 'is_active' => true]);
            }
        });

        return back()->with('status', 'تنظیمات ذخیره شد.');
    }
}
