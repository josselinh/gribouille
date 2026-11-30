<?php

namespace App\Models;

use App\Enums\WordVote;
use App\Models\Builders\WordBuilder;
use Database\Factories\WordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Touches;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A word belongs to exactly one group and has no visibility of its own:
 * it is visible to whoever can see its group. Adding, renaming or deleting
 * a word updates the group's `updated_at`. Its author (`created_by`) becomes null
 * when they delete their account: the word stays in the group. Whoever renamed it last (`updated_by`) is
 * recorded the same way, null until it is renamed.
 *
 * In a group open to contributions, users vote for or against a word (`word_votes`); the votes
 * are an indicator for the contributors, and the export may leave out the words whose score is too low.
 *
 * @property int|null $score
 * @property int|null $upvotes_count
 * @property int|null $downvotes_count
 * @property int|null $my_vote
 */
#[Fillable(['name'])]
#[Touches(['wordGroup'])]
#[UseEloquentBuilder(WordBuilder::class)]
class Word extends Model
{
    /** @use HasFactory<WordFactory> */
    use HasFactory, HasUuids;

    /**
     * Longest word that Skribbl.io accepts in a custom word list.
     */
    public const int NAME_MAX_LENGTH = 32;

    /**
     * @return BelongsTo<WordGroup, $this>
     */
    public function wordGroup(): BelongsTo
    {
        return $this->belongsTo(WordGroup::class);
    }

    /**
     * The author of the word, null once they deleted their account.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The user who renamed the word last.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Renames the word, recording who did it; a name left as it is changes nothing.
     */
    public function renameBy(string $name, User $user): void
    {
        $this->name = $name;
        if (! $this->isDirty('name')) {
            return;
        }
        $this->updater()->associate($user);
        $this->save();
    }

    public function isCreatedBy(User $user): bool
    {
        return $this->created_by === $user->getKey();
    }

    /**
     * Users who voted for or against the word, with the vote as `pivot.value` (+1 or -1).
     *
     * @return BelongsToMany<User, $this>
     */
    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'word_votes')->withPivot('value')->withTimestamps();
    }

    /**
     * Records the user's vote, replacing their previous one.
     */
    public function voteFor(User $user, WordVote $vote): void
    {
        $this->voters()->syncWithoutDetaching([$user->getKey() => ['value' => $vote->score()]]);
    }

    /**
     * Removes the user's vote, if any.
     */
    public function removeVoteOf(User $user): void
    {
        $this->voters()->detach($user);
    }

    /**
     * Same attributes as `WordBuilder::withVotes()`, on an already retrieved model.
     */
    public function loadVotes(User $user): static
    {
        $this->loadCount([
            'voters as upvotes_count' => fn (Builder $query) => $query->where('word_votes.value', 1),
            'voters as downvotes_count' => fn (Builder $query) => $query->where('word_votes.value', -1),
        ]);
        $this->setAttribute('my_vote', $this->voters()->whereKey($user->getKey())->value('word_votes.value'));

        return $this;
    }
}
