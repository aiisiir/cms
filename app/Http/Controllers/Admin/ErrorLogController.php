<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ListFilter;
use App\Http\Controllers\Controller;
use App\Models\ErrorLog;
use Illuminate\Http\Request;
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

        return view('admin.errors.index', ['errors' => $query->paginate(30)->withQueryString()]);
    }

    public function show(ErrorLog $error): View
    {
        return view('admin.errors.show', ['error' => $error]);
    }
}
