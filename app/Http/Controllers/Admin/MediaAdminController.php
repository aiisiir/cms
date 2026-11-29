<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Locale, MediaAsset, Site};
use App\Services\MediaStore;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The media library: upload (several files, also by drag & drop), browse, edit texts, delete.
 * Renders: resources/views/admin/media/index.blade.php and edit.blade.php. Needs media.manage.
 * Every file goes through App\Services\MediaStore (type from content, size/pixel limits, random name).
 * Deleting a file that content still uses is refused; "delete everywhere" is a separate, explicit button.
 */
class MediaAdminController extends Controller
{
    public function index(Request $request): View
    {
        $kind = in_array($request->query('kind'), ['image', 'file', 'video', 'audio'], true) ? $request->query('kind') : null;

        return view('admin.media.index', [
            'assets' => MediaAsset::query()->when($kind, fn ($q) => $q->where('kind', $kind))->orderByDesc('id')->paginate(40)->withQueryString(),
            'kind' => $kind,
            'maxKb' => config('cms.media.max_kb'),
        ]);
    }

    /** One or many files. Answers JSON for the drag & drop script, a redirect for a plain form post. */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:20'], 'files.*' => ['file']]);

        $uploaded = $errors = [];
        foreach ($request->file('files') as $file) {
            try {
                $asset = MediaStore::store($file, ['created_by' => Auth::id()]);
                $uploaded[] = ['id' => $asset->id, 'name' => $asset->name];
            } catch (InvalidArgumentException $e) {
                $errors[] = ['file' => $file->getClientOriginalName(), 'message' => $e->getMessage()];
            }
        }
        if ($request->expectsJson()) {
            return response()->json(['uploaded' => $uploaded, 'errors' => $errors]);
        }

        return back()->with('status', count($uploaded).' فایل بارگذاری شد.')->withErrors($errors ? ['upload' => implode(' | ', array_map(fn ($e) => $e['file'].': '.$e['message'], $errors))] : []);
    }

    public function edit(MediaAsset $asset): View
    {
        return view('admin.media.edit', [
            'asset' => $asset,
            'locales' => Locale::query()->where('site_id', Site::defaultId())->orderBy('code')->get(),
            'usage' => $asset->usageCount(),
            'users' => $asset->usages(),
        ]);
    }

    public function update(Request $request, MediaAsset $asset): RedirectResponse
    {
        $asset->update($request->validate([
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'alt' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'language' => ['required', Rule::exists('locales', 'code')->where('site_id', Site::defaultId())],
        ]) + ['title' => null, 'alt' => null, 'summary' => null, 'duration' => null, 'updated_by' => Auth::id()]);

        return back()->with('status', 'ذخیره شد.');
    }

    /** Refused while the file is attached to anything. */
    public function destroy(MediaAsset $asset): RedirectResponse
    {
        try {
            $asset->delete();
        } catch (\DomainException $e) {
            return back()->withErrors(['delete' => 'حذف نشد: این فایل به این موردها پیوست است — '.$asset->usages()->map(fn ($r) => $r->title ?: $r->name)->implode('، ').'.']);
        }

        return redirect()->route('admin.media')->with('status', 'فایل حذف شد.');
    }

    /** Explicit: takes the file off every item that uses it, then deletes it. */
    public function destroyEverywhere(Request $request, MediaAsset $asset): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'برای حذف از همه‌جا باید تأیید را بزنید.']);
        $asset->deleteEverywhere();

        return redirect()->route('admin.media')->with('status', 'فایل از همه‌جا برداشته و حذف شد.');
    }
}
