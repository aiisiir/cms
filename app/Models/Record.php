<?php

namespace App\Models;

use App\Enums\Status;
use App\Support\Slug;
use App\Models\Concerns\{Audited, BelongsToSite, Revisable, SanitizesContent, Taxonomy, Translatable};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A content item of a collection. Shown only on pages of the same language and only when published. */
class Record extends Model
{
    use Audited, BelongsToSite, Revisable, SanitizesContent, Taxonomy, Translatable;

    protected $fillable = ['site_id', 'collection_id', 'language', 'title', 'name', 'slug', 'summary', 'content', 'url', 'link_mode', 'icon', 'media_id', 'record_date', 'status', 'publish_at', 'position', 'extra', 'created_by', 'updated_by'];

    /** Same defaults as the table, so a model that was just created behaves like one loaded from the database. */
    protected $attributes = ['status' => 'draft', 'position' => 0, 'link_mode' => 'detail'];

    /** The slug is made from the name once, on create; later renames never change a published URL. */
    protected static function booted(): void
    {
        static::creating(function (self $r): void {
            $r->slug = $r->slug ?: $r->uniqueSlug();
        });
    }

    /** name, name-2, name-3 ... free in this site and language. shortcut: no lock, a race ends in the unique key's error; retry in the panel. */
    private function uniqueSlug(): string
    {
        $base = Slug::make((string) $this->name);
        $slug = $base;
        for ($n = 2; static::query()->where(['site_id' => $this->site_id, 'language' => $this->language, 'slug' => $slug])->exists(); $n++) {
            $slug = mb_substr($base, 0, 150).'-'.$n;
        }

        return $slug;
    }

    protected function casts(): array
    {
        return ['status' => Status::class, 'record_date' => 'datetime', 'publish_at' => 'datetime', 'extra' => 'array'];
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** What a page shows: published records of the page's language. */
    public function scopeForLanguage(Builder $q, string $language): Builder
    {
        return $q->where('status', Status::Published)->where('language', $language);
    }
}
