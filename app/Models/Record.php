<?php

namespace App\Models;

use App\Enums\Status;
use App\Support\{Jalali, Slug};
use Carbon\CarbonImmutable;
use App\Models\Concerns\{Audited, TrashesAtomically, BelongsToSite, HasMedia, Revisable, SanitizesContent, Taxonomy, Translatable};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A content item of a collection. Shown only on pages of the same language and only when published. */
class Record extends Model
{
    use TrashesAtomically, Audited, BelongsToSite, HasMedia, Revisable, SanitizesContent, Taxonomy, Translatable;

    protected $fillable = ['site_id', 'collection_id', 'language', 'title', 'name', 'slug', 'summary', 'content', 'url', 'link_mode', 'icon', 'head_items', 'record_date', 'status', 'publish_at', 'position', 'extra', 'created_by', 'updated_by'];

    /** Same defaults as the table, so a model that was just created behaves like one loaded from the database. */
    protected $attributes = ['status' => 'draft', 'position' => 0, 'link_mode' => 'detail'];

    /** Set while a new record carries a temporary slug because its wanted slug was taken (see boot()). */
    private ?string $wantedSlug = null;

    /**
     * The slug is made once, on create: from the title, or the name when there is no title. If it is taken,
     * the record id is appended (news, news-57). Later renames never change a published URL.
     * Its created listener is registered in boot() BEFORE the traits' ones, so revisions and audit see the final slug.
     */
    protected static function boot(): void
    {
        static::created(function (self $r): void {
            if ($r->wantedSlug === null) {
                return;
            }
            $r->slug = $r->wantedSlug.'-'.$r->id;
            static::query()->whereKey($r->id)->update(['slug' => $r->slug]);
            $r->syncOriginalAttribute('slug');
            $r->wantedSlug = null;
        });

        parent::boot();
    }

    /** Runs after the traits' creating hooks, so site_id and language are already filled when the slug is checked. */
    protected static function booted(): void
    {
        // The Jalali day is stored beside the Gregorian instant (same display timezone as the views use).
        static::saving(function (self $r): void {
            $r->record_date ??= now();
            if ($r->record_date_jalali === null || $r->isDirty('record_date')) {
                $r->record_date_jalali = Jalali::format(CarbonImmutable::instance($r->record_date)->setTimezone(config('cms.display_timezone')), 'Y/m/d');
            }
        });

        static::creating(function (self $r): void {
            if ($r->slug) {
                return;
            }
            $base = mb_substr(Slug::make((string) ($r->title ?: $r->name)), 0, 140);
            $taken = static::withTrashed()->where(['site_id' => $r->site_id, 'language' => $r->language, 'slug' => $base])->exists();
            // The id does not exist yet: park a random slug and swap it for base-id right after the insert.
            $r->slug = $taken ? $base.'-'.Str::lower(Str::random(12)) : $base;
            $r->wantedSlug = $taken ? $base : null;
        });
    }

    protected function casts(): array
    {
        return ['status' => Status::class, 'record_date' => 'datetime', 'publish_at' => 'datetime', 'extra' => 'array', 'head_items' => 'array'];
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
