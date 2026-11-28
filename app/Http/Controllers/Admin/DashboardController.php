<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Http\Controllers\Controller;
use App\Models\{ErrorLog, MediaAsset, Module, Page, Record};
use Illuminate\View\View;

/**
 * The panel's first screen: how much content exists. Counts are cheap COUNT queries.
 * Renders: resources/views/admin/dashboard.blade.php (layout: admin.layout).
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'counts' => ['pages' => Page::count(), 'records' => Record::count(), 'modules' => Module::count(), 'media' => MediaAsset::count()],
            // Only the super admin sees server errors (the diagnostics permission is never assignable).
            'errors24h' => auth()->user()->hasPermission(Permission::Diagnostics) ? ErrorLog::where('created_at', '>=', now()->subDay())->count() : null,
        ]);
    }
}
