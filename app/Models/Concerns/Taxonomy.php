<?php

namespace App\Models\Concerns;

use App\Models\{Category, Keyword};
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;

/**
 * Categories and keywords of a content item (polymorphic pivots `categorizables` / `keywordables`).
 * Pivot rows have no foreign key to their subject, so they are detached when the subject is deleted.
 */
trait Taxonomy
{
    use Cleanup;

    public static function bootTaxonomy(): void
    {
        static::onGone(function ($m): void {
            $m->categories()->detach();
            $m->keywords()->detach();
        });
    }

    public function categories(): MorphToMany
    {
        return $this->morphToMany(Category::class, 'subject', 'categorizables');
    }

    /** Replaces this item's categories; leaves only (see Category::assertLeaves). */
    public function syncCategories(array $ids): void
    {
        Category::assertLeaves($ids);
        $this->categories()->sync($ids);
    }

    public function keywords(): MorphToMany
    {
        return $this->morphToMany(Keyword::class, 'subject', 'keywordables');
    }

    /**
     * Replaces this item's keywords. Words are normalised, de-duplicated and shared per site+language.
     * INSERT IGNORE + select (instead of find-or-create) is safe when two editors add the same word at once.
     *
     * @param  list<string>  $words
     */
    public function syncKeywords(array $words): void
    {
        DB::transaction(function () use ($words): void {
            $words = array_values(array_unique(array_filter(array_map(Keyword::normalize(...), $words), 'strlen')));
            $scope = ['site_id' => $this->site_id, 'language' => $this->language];

            if ($words !== []) {
                Keyword::query()->insertOrIgnore(array_map(fn (string $word) => $scope + ['word' => $word], $words));
            }
            $this->keywords()->sync(Keyword::query()->where($scope)->whereIn('word', $words)->pluck('id')->all());
        });
    }
}
