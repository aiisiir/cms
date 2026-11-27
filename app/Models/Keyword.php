<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;

/** Normalised keyword unique per site+language; attach with Taxonomy::syncKeywords(). */
class Keyword extends Model
{
    use BelongsToSite;

    public $timestamps = false;

    protected $fillable = ['site_id', 'language', 'word'];

    /** One spelling per word: Arabic ي/ك, diacritics, ZWNJ and case are folded so searches and tags match. */
    public static function normalize(string $word): string
    {
        $word = strtr($word, ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ', "\u{200D}" => ' ']);
        $word = (string) preg_replace('/\p{Mn}+/u', '', $word);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $word)));
    }
}
