<?php

namespace App\Models\Concerns;

use App\Models\{Category, Keyword};
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait Taxonomy
{
    public function categories(): MorphToMany
    {
        return $this->morphToMany(Category::class, 'subject', 'categorizables');
    }

    public function keywords(): MorphToMany
    {
        return $this->morphToMany(Keyword::class, 'subject', 'keywordables');
    }

    /** @param list<string> $words typed by the editor; normalised, de-duplicated, created per site+language */
    public function syncKeywords(array $words): void
    {
        $ids = [];
        foreach (array_unique(array_filter(array_map([Keyword::class, 'normalize'], $words))) as $word) {
            $ids[] = Keyword::firstOrCreate(['site_id' => $this->site_id, 'language' => $this->language, 'word' => $word])->id;
        }
        $this->keywords()->sync($ids);
    }
}
