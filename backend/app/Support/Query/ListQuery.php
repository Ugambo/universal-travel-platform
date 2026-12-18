<?php

namespace App\Support\Query;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Applies whitelisted search / sort / pagination from query params:
 *   ?search=...&sort=-created_at&per_page=25&page=2
 */
final class ListQuery
{
    /**
     * @param  list<string>  $searchable  columns searched with LIKE
     * @param  list<string>  $sortable  columns allowed in ?sort
     */
    public static function paginate(Builder $query, Request $request, array $searchable = [], array $sortable = ['created_at'], string $defaultSort = '-created_at'): LengthAwarePaginator
    {
        $search = trim((string) $request->query('search', ''));
        if ($search !== '' && $searchable !== []) {
            $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $query->where(function (Builder $q) use ($searchable, $like) {
                foreach ($searchable as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        $sort = (string) $request->query('sort', $defaultSort);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        if (! in_array($column, $sortable, true)) {
            $column = ltrim($defaultSort, '-');
            $direction = str_starts_with($defaultSort, '-') ? 'desc' : 'asc';
        }
        $query->orderBy($query->getModel()->qualifyColumn($column), $direction)->orderBy($query->getModel()->getQualifiedKeyName(), $direction);

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return $query->paginate($perPage)->withQueryString();
    }
}
