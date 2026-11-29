<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Collection, Site};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Collections: the named lists records live in (News, Footer links, Contact channels ...).
 * Renders: resources/views/admin/collections/index.blade.php (the list and the "new collection" form).
 * Needs records.manage. shortcut: no rename/delete screen yet; a collection with records cannot be deleted anyway (RESTRICT).
 */
class CollectionAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.collections.index', ['collections' => Collection::query()->withCount('records')->orderBy('title')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-]+$/', Rule::unique('collections', 'name')->where('site_id', Site::defaultId())],
            'type_key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_-]+$/'],
        ]);
        Collection::create($data);

        return back()->with('status', 'مجموعه ساخته شد.');
    }
}
