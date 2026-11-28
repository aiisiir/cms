<?php

namespace App\Models\Concerns;

/**
 * "Duplicate" for named, per-site records (templates, views): a copy titled "<title> (copy)" whose
 * `name` is made unique inside the site (name-copy, name-copy-2, ...). A copy is never a preset.
 */
trait DuplicatesWithUniqueName
{
    public function duplicate(): static
    {
        // replicate() already leaves out the key and timestamps; derived/owner columns start fresh.
        $copy = $this->replicate(['parts', 'created_by', 'updated_by']);
        $copy->title = $this->title.' (copy)';
        $copy->name = $this->uniqueCopyName();
        if (array_key_exists('is_preset', $this->getAttributes())) {
            $copy->is_preset = false;
        }
        $copy->save();

        return $copy;
    }

    private function uniqueCopyName(): string
    {
        $base = mb_substr($this->name, 0, 90).'-copy';
        $name = $base;
        for ($n = 2; static::query()->where('site_id', $this->site_id)->where('name', $name)->exists(); $n++) {
            $name = $base.'-'.$n;
        }

        return $name;
    }
}
