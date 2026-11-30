<?php

namespace App\Models\Builders\Concerns;

/**
 * Name search for the builders of models with a `name` column.
 */
trait SearchesByName
{
    /**
     * Keeps the records whose name contains the search (case-insensitive, LIKE wildcards are literal).
     * An empty search keeps everything.
     */
    public function nameContains(?string $search): static
    {
        $search = trim((string) $search);

        return $this->when($search !== '', fn (self $query) => $query->where(
            $this->qualifyColumn('name'), 'like', '%'.self::escapeLike($search).'%',
        ));
    }

    /**
     * Puts the names starting with the search first.
     */
    public function orderByNameRelevance(?string $search): static
    {
        $search = trim((string) $search);

        return $this->when($search !== '', fn (self $query) => $query->orderByRaw(
            $this->qualifyColumn('name').' like ? desc', [self::escapeLike($search).'%'],
        ));
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
