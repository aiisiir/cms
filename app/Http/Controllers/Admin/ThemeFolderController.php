<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ThemeFolders;
use Illuminate\View\View;

/**
 * The folders of public/theme (the zip contents of full-HTML templates): which template and which pages use each, how big, and
 * which are unused or waiting in the trash. Read-only. Permission templates.manage.  Renders: resources/views/admin/themes/index.blade.php.
 */
class ThemeFolderController extends Controller
{
    public function index(ThemeFolders $folders): View
    {
        return view('admin.themes.index', ['folders' => $folders->listing(), 'days' => config('cms.trash_days')]);
    }
}
