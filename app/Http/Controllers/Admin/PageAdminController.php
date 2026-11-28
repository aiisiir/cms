<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\View\View;

/**
 * Page list as the page tree (parent/position), one row per page, children indented.
 * Renders: resources/views/admin/pages/index.blade.php.  Needs the pages.manage permission (route middleware).
 */
class PageAdminController extends Controller
{
    public function index(): View
    {
        $byParent = Page::query()->orderBy('position')->orderBy('id')->get()->groupBy(fn (Page $p) => $p->parent_id ?? 0);

        return view('admin.pages.index', ['rows' => $this->flatten($byParent, 0, 0)]);
    }

    /**
     * Depth-first walk of the tree into a flat list of [page, depth].
     * shortcut: a corrupt cycle cannot loop forever because every page is visited once (groupBy), but cap the depth anyway.
     *
     * @return list<array{0: Page, 1: int}>
     */
    private function flatten($byParent, int $parent, int $depth): array
    {
        $rows = [];
        foreach ($byParent->get($parent, []) as $page) {
            $rows[] = [$page, $depth];
            if ($depth < 20) {
                array_push($rows, ...$this->flatten($byParent, $page->id, $depth + 1));
            }
        }

        return $rows;
    }
}
