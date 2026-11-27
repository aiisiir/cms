<?php

namespace App\Models\Concerns;

use App\Models\TranslationGroup;
use InvalidArgumentException;

/** Manual hreflang: members of one translation group are each other's alternates (one per language). */
trait Translatable
{
    /** Other-language members of this item's group. */
    public function alternates()
    {
        return static::query()->where('translation_group_id', $this->translation_group_id ?? 0)->whereKeyNot($this->getKey());
    }

    public function linkTranslation(self $other): void
    {
        if ($other->is($this) || $other->site_id !== $this->site_id) {
            throw new InvalidArgumentException('Pick another item of the same site.');
        }
        if ($other->translation_group_id !== null && $other->translation_group_id !== $this->translation_group_id) {
            throw new InvalidArgumentException('That item already belongs to another translation group.');
        }
        $group = $this->translation_group_id;
        $clash = $group !== null && static::query()->where('translation_group_id', $group)->where('language', $other->language)->whereKeyNot($other->id)->exists();
        if ($other->language === $this->language || $clash) {
            throw new InvalidArgumentException('The group already has an item in that language.');
        }
        $group ??= TranslationGroup::create()->id;
        $this->forceFill(['translation_group_id' => $group])->save();
        $other->forceFill(['translation_group_id' => $group])->save();
    }

    public function unlinkTranslation(): void
    {
        $group = $this->translation_group_id;
        $this->forceFill(['translation_group_id' => null])->save();
        if ($group !== null && static::query()->where('translation_group_id', $group)->count() < 2) {
            static::query()->where('translation_group_id', $group)->update(['translation_group_id' => null]);
            TranslationGroup::query()->whereKey($group)->delete();
        }
    }
}
