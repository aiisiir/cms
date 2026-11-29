<?php

namespace App\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Search (?q), exact filters (?status=...) and sorting (?sort=&dir=) for the panel lists.
 * Only whitelisted columns ever reach SQL; the search text is escaped so % and _ are plain characters.
 * Used by: MediaAdminController, RecordAdminController, PageAdminController -> admin/partials/list-filter.blade.php.
 */
final class ListFilter
{
    /**
     * @param  list<string>  $search  columns searched for ?q
     * @param  array<string, list<string>>  $filters  column => allowed values
     * @param  list<string>  $sortable  columns ?sort may name; the first is the default (descending)
     */
    public static function apply(Builder $query, Request $request, array $search, array $filters, array $sortable): Builder
    {
        if (($q = trim((string) $request->query('q'))) !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
            $query->where(fn (Builder $w) => collect($search)->each(fn ($col) => $w->orWhereRaw($w->getGrammar()->wrap($col)." LIKE ? ESCAPE '!'", [$like])));
        }
        foreach ($filters as $col => $allowed) {
            if (in_array($request->query($col), $allowed, true)) {
                $query->where($col, $request->query($col));
            }
        }
        $sort = in_array($request->query('sort'), $sortable, true) ? $request->query('sort') : $sortable[0];
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $dir)->orderByDesc('id');
    }

    /** True when the user narrowed the list (search or a filter), so a tree may be shown flat. */
    public static function active(Request $request, array $filters): bool
    {
        return trim((string) $request->query('q')) !== '' || collect($filters)->keys()->contains(fn ($c) => $request->query($c) !== null && $request->query($c) !== '');
    }
}
