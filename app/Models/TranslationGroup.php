<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Anchor row of a manual hreflang group; members point to it with `translation_group_id` (see Translatable). */
class TranslationGroup extends Model
{
    public const UPDATED_AT = null;
}
