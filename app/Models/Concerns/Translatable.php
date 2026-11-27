<?php

namespace App\Models\Concerns;

use App\Models\TranslationGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Manual hreflang. Items of one translation group are each other's alternates, one per language.
 * Linking = joining a group, so the relation is symmetric and transitive by construction
 * (pick "about-us" from the dropdown on "about" and both now list each other, and any third item).
 *
 * Link/unlink run in a transaction and judge the locked, fresh rows (never the in-memory copies).
 */
trait Translatable
{
    /** The other-language members of this item's group (empty query when ungrouped). */
    public function alternates(): Builder
    {
        return static::query()->where('translation_group_id', $this->translation_group_id ?? 0)->whereKeyNot($this->getKey());
    }

    public function linkTranslation(self $other): void
    {
        DB::transaction(function () use ($other): void {
            $rows = static::query()->whereKey([$this->getKey(), $other->getKey()])->lockForUpdate()->get()->keyBy(fn ($m) => $m->getKey());
            $self = $rows[$this->getKey()] ?? throw new InvalidArgumentException('Item no longer exists.');
            $peer = $rows[$other->getKey()] ?? throw new InvalidArgumentException('Item no longer exists.');

            if ($peer->is($self) || $peer->site_id !== $self->site_id) {
                throw new InvalidArgumentException('Pick another item of the same site.');
            }
            if ($peer->translation_group_id !== null && $peer->translation_group_id !== $self->translation_group_id) {
                throw new InvalidArgumentException('That item already belongs to another translation group.');
            }
            $languageTaken = $self->translation_group_id !== null
                && static::query()->where('translation_group_id', $self->translation_group_id)->where('language', $peer->language)->whereKeyNot($peer->getKey())->exists();
            if ($peer->language === $self->language || $languageTaken) {
                throw new InvalidArgumentException('The group already has an item in that language.');
            }

            $group = $self->translation_group_id ?? TranslationGroup::create()->getKey();
            $self->forceFill(['translation_group_id' => $group])->save();
            $peer->forceFill(['translation_group_id' => $group])->save();
        });

        $this->refresh();
    }

    /** Leaves the group; a group left with fewer than two members is dissolved. */
    public function unlinkTranslation(): void
    {
        DB::transaction(function (): void {
            $group = static::query()->whereKey($this->getKey())->lockForUpdate()->value('translation_group_id');
            if ($group === null) {
                return;
            }
            static::query()->whereKey($this->getKey())->update(['translation_group_id' => null]);
            if (static::query()->where('translation_group_id', $group)->count() < 2) {
                static::query()->where('translation_group_id', $group)->update(['translation_group_id' => null]);
                TranslationGroup::query()->whereKey($group)->delete();
            }
        });

        $this->refresh();
    }
}
