<?php

namespace App\Models\Builders;

use App\Models\Builders\Concerns\SearchesByName;
use App\Models\User;
use App\Models\Word;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * @extends Builder<Word>
 */
class WordBuilder extends Builder
{
    use SearchesByName;

    public function writtenBy(User $user): static
    {
        return $this->whereBelongsTo($user, 'creator');
    }

    /**
     * Adds `upvotes_count`, `downvotes_count` and the given user's vote (`my_vote`: +1, -1 or null, always
     * null for a guest) to each record, computed in the same query (see Word::loadVotes()).
     */
    public function withVotes(?User $user): static
    {
        return $this
            ->withCount([
                'voters as upvotes_count' => fn (Builder $query) => $query->where('word_votes.value', 1),
                'voters as downvotes_count' => fn (Builder $query) => $query->where('word_votes.value', -1),
            ])
            ->when($user, fn (self $query, User $user) => $query->addSelect([
                'my_vote' => self::votesQuery()->select('value')->where('user_id', $user->getKey()),
            ]));
    }

    /**
     * Adds the `score` of each record: upvotes minus downvotes, 0 without votes.
     */
    public function withScore(): static
    {
        return $this->addSelect(['score' => self::votesQuery()->selectRaw('coalesce(sum(value), 0)')]);
    }

    /**
     * What the Skribbl.io export needs of each word (its name and `score`), sorted by name.
     */
    public function forExport(): static
    {
        return $this->select(['words.id', 'words.word_group_id', 'words.name'])->withScore()->orderBy('words.name');
    }

    /**
     * The best scored words first, then by name.
     */
    public function orderByBestScore(): static
    {
        return $this->orderBy(self::votesQuery()->selectRaw('coalesce(sum(value), 0)'), 'desc')->orderBy('words.name');
    }

    /**
     * The votes of the word being selected, for subqueries.
     */
    private static function votesQuery(): QueryBuilder
    {
        return DB::table('word_votes')->whereColumn('word_votes.word_id', 'words.id');
    }
}
