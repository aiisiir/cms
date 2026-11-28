<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * "Module X sits in part P of page Y at position N". The part is a KEY (the name after PART_), not a
 * row of the template, so templates can change freely; see Page::hiddenPlacements().
 */
class ModulePlacement extends Model
{
    public $timestamps = false;

    protected $fillable = ['page_id', 'part_key', 'module_id', 'position'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /**
     * Moves this placement to another part of the SAME page, at the end of that part. Used to rescue a
     * module out of a part the template no longer has. The target part must exist in the page's template.
     */
    public function moveToPart(string $partKey): void
    {
        DB::transaction(function () use ($partKey): void {
            $page = Page::query()->with('template')->lockForUpdate()->findOrFail($this->page_id);
            if (! in_array($partKey, $page->template?->parts ?? [], true)) {
                throw new InvalidArgumentException("The page's template has no part named {$partKey}.");
            }
            if (static::query()->where(['page_id' => $this->page_id, 'part_key' => $partKey, 'module_id' => $this->module_id])->exists()) {
                throw new InvalidArgumentException('That module is already in the target part.');
            }

            $this->update(['part_key' => $partKey, 'position' => (int) static::query()->where(['page_id' => $this->page_id, 'part_key' => $partKey])->max('position') + 1]);
        });
    }
}
