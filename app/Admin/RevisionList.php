<?php

namespace App\Admin;

use Illuminate\Database\Eloquent\Model;

/**
 * The history shown under a page/record form: newest first, each version with who made it, when, its note
 * ("restored from version 3") and WHICH FIELDS differ from the version before it.
 * Used by: PageAdminController, RecordAdminController -> admin/partials/revisions.blade.php.
 */
final class RevisionList
{
    /** @return list<array{version: int, note: ?string, who: ?string, at: \Carbon\CarbonInterface, changed: list<string>}> */
    public static function for(Model $subject, int $limit = 20): array
    {
        $revisions = $subject->revisions()->with('creator:id,name')->limit($limit + 1)->get()->values();

        return $revisions->take($limit)->map(fn ($r, $i) => [
            'version' => $r->version_no,
            'note' => $r->note,
            'who' => $r->creator?->name,
            'at' => $r->created_at,
            'changed' => isset($revisions[$i + 1]) ? array_keys($r->diff($revisions[$i + 1])) : [],
        ])->all();
    }
}
