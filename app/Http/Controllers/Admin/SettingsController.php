<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Locale, Site};
use Illuminate\Http\{RedirectResponse, Request};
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
        return view('admin.settings.edit', ['site' => Site::findOrFail(Site::defaultId()), 'locales' => Locale::where('site_id', Site::defaultId())->orderBy('code')->get()]);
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

        DB::transaction(function () use ($site, $data): void {
            $site->update(['name' => $data['name'], 'domain' => $data['domain'] ?? null, 'default_language' => $data['default_language'], 'is_active' => ! empty($data['is_active']), 'builder_css' => ! empty($data['builder_css'])]);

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
