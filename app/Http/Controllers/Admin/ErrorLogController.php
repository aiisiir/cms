<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ListFilter;
use App\Http\Controllers\Controller;
use App\Models\ErrorLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The error log: find a failure by the reference code (E-XXXXXXXX) a visitor or editor reported.
 * Super admin only (diagnostics.view). Renders: resources/views/admin/errors/{index,show}.blade.php.
 */
class ErrorLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = ListFilter::apply(ErrorLog::query(), $request, ['code', 'class', 'message', 'path'], [], ['id']);

        // from/to are days in the display timezone; the column is stored in the app timezone.
        foreach (['from' => 'startOfDay', 'to' => 'endOfDay'] as $key => $edge) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key))) {
                $day = Carbon::parse($request->query($key), config('cms.display_timezone'))->$edge()->setTimezone(config('app.timezone'));
                $query->where('created_at', $key === 'from' ? '>=' : '<=', $day);
            }
        }

        return view('admin.errors.index', ['errors' => $query->paginate(30)->withQueryString()]);
    }

    public function show(ErrorLog $error): View
    {
        return view('admin.errors.show', ['error' => $error]);
    }
}
