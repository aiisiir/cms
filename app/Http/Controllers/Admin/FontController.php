<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Support\{Audit, SiteFonts};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\File;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * The site's fonts: upload a font file with its family name, weight and style; every public page then gets the @font-face rules (App\Support\SiteFonts).
 * Files live in public/fonts under generated names; the real format is checked by the file's first bytes, not only its extension.
 */
class FontController extends Controller
{
    public function index(): View
    {
        return view('admin.fonts.index', ['fonts' => Site::findOrFail(Site::defaultId())->fonts ?? [], 'weights' => SiteFonts::WEIGHTS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'family' => ['required', 'string', 'regex:'.SiteFonts::FAMILY_RULE],
            'weight' => ['required', Rule::in(SiteFonts::WEIGHTS)],
            'style' => ['required', Rule::in(['normal', 'italic'])],
            'font' => ['required', 'file', 'max:3072', 'extensions:woff2,woff,ttf,otf'],
        ], ['family.regex' => 'نام خانواده فقط حروف انگلیسی، رقم، فاصله، - و _ دارد (مثل Vazirmatn).', 'font.max' => 'فایل فونت حداکثر ۳ مگابایت است.', 'font.extensions' => 'فقط woff2، woff، ttf یا otf.']);

        $ext = strtolower($request->file('font')->getClientOriginalExtension());
        $head = (string) file_get_contents($request->file('font')->getRealPath(), false, null, 0, 4);
        in_array($head, SiteFonts::TYPES[$ext][1] ?? [], true) || throw ValidationException::withMessages(['font' => 'محتوای فایل با پسوندش یک فونت واقعی نیست.']);

        $id = bin2hex(random_bytes(4));
        $file = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $data['family']), '-')).'-'.$data['weight'].($data['style'] === 'italic' ? 'i' : '').'-'.$id.'.'.$ext;
        File::ensureDirectoryExists(public_path('fonts'));
        $request->file('font')->move(public_path('fonts'), $file);

        $site = Site::findOrFail(Site::defaultId());
        $site->forceFill(['fonts' => [...($site->fonts ?? []), ['id' => $id, 'family' => $data['family'], 'weight' => (int) $data['weight'], 'style' => $data['style'], 'file' => $file]]])->save();

        Audit::log('site.font_added', $site, ['family' => $data['family'], 'file' => $file]);

        return back()->with('status', 'فونت اضافه شد؛ در همهٔ صفحه‌ها با نام «'.$data['family'].'» قابل استفاده است.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $site = Site::findOrFail(Site::defaultId());
        $font = collect($site->fonts ?? [])->firstWhere('id', $id) ?? abort(404);
        $site->forceFill(['fonts' => collect($site->fonts)->reject(fn ($f) => $f['id'] === $id)->values()->all() ?: null])->save();
        File::delete(public_path('fonts/'.basename($font['file'])));
        Audit::log('site.font_removed', $site, ['family' => $font['family'], 'file' => $font['file']]);

        return back()->with('status', 'فونت حذف شد.');
    }
}
