<?php

namespace App\Services;

use App\Enums\Status;
use App\Models\{Module, ModulePlacement, Page};
use Illuminate\Support\Facades\DB;

/**
 * "Copy a whole page": the page itself (title, content, template, language), its categories and
 * keywords, and its module placements. All in one transaction, so a failed copy leaves nothing behind.
 *
 * - The copy is always a DRAFT with a fresh slug (<slug>-copy, -copy-2, ...): a copy must never go live by accident.
 * - Modules are SHARED by default (the copy points at the same module objects, which is what a shared
 *   footer/menu wants). Pass $cloneModules = true to give the copy its own independent modules.
 * - Records are never copied: modules keep showing the same records.
 * - The copy is not part of any translation group (hreflang pairs are chosen by hand).
 * - Where it lands is decided like a move: inside / before / after $target (null = end of the root level).
 */
final class PageCopier
{
    public function copy(Page $source, ?Page $target, string $mode = 'inside', bool $cloneModules = false): Page
    {
        return DB::transaction(function () use ($source, $target, $mode, $cloneModules): Page {
            $source = Page::query()->findOrFail($source->getKey());

            $copy = $source->replicate(['translation_group_id', 'parent_id', 'position', 'is_home', 'created_by', 'updated_by']);
            $copy->name = $source->name.' (copy)';
            $source->title !== null && $copy->title = $source->title.' (copy)';
            $copy->slug = $this->uniqueSlug($source);
            $copy->status = Status::Draft;
            $copy->publish_at = null;
            $copy->save();

            $copy->categories()->sync($source->categories()->pluck('categories.id')->all());
            $copy->keywords()->sync($source->keywords()->pluck('keywords.id')->all());

            $clones = []; // source module id => its clone: a module repeated on the page is cloned ONCE and stays repeated
            foreach ($source->placements()->with('module')->get()->filter(fn ($p) => $p->module !== null) as $placement) { // a module in the trash is not copied
                ModulePlacement::create([
                    'page_id' => $copy->id,
                    'part_key' => $placement->part_key,
                    'module_id' => $cloneModules ? ($clones[$placement->module_id] ??= $this->cloneModule($placement->module)->id) : $placement->module_id,
                    'position' => $placement->position,
                ]);
            }

            $copy->moveTo($target, $mode);

            return $copy;
        });
    }

    /** A new module with the same settings and category filter (used for page copies and the layout screen's duplicate button). */
    public function cloneModule(Module $module): Module
    {
        $clone = $module->replicate(['created_by', 'updated_by']);
        $clone->save();
        $clone->categories()->sync($module->categories()->pluck('categories.id')->all());

        return $clone;
    }

    private function uniqueSlug(Page $source): string
    {
        $base = mb_substr($source->slug, 0, 150).'-copy';
        $slug = $base;
        for ($n = 2; Page::query()->where(['site_id' => $source->site_id, 'language' => $source->language, 'slug' => $slug])->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}
