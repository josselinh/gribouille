<?php

namespace Database\Seeders\Concerns;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Models\GroupCollection;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creates the users, groups and collections of the seeded community, with real names and words (no Faker), dates
 * spread in the past and the contributions of other users. A user is known by a key, their email being
 * "{key}@example.com" and their password "password".
 *
 * @phpstan-type WordGroupSpec array{author: string, visibility: Visibility, open: bool, members_only?: bool, days_ago: int, words: list<string>, contributions?: array<string, list<string>>}
 * @phpstan-type GroupCollectionSpec array{author: string, visibility: Visibility, open: bool, members_only?: bool, days_ago: int, groups: list<string>, contributions?: array<string, list<string>>}
 */
trait SeedsCommunity
{
    /**
     * Days between the creation of an item and its last update by its creator; contributions come in between.
     */
    private const int CREATION_LEAD_DAYS = 21;

    /**
     * Users already created or found, by key.
     *
     * @var array<string, User>
     */
    private array $communityUsers = [];

    private ?string $hashedPassword = null;

    public static function email(string $key): string
    {
        return "{$key}@example.com";
    }

    /**
     * Deletes the given users, which deletes everything they created, so that the seeder can run again.
     *
     * @param  list<string>  $keys
     */
    protected function deleteUsers(array $keys): void
    {
        User::query()->whereIn('email', array_map(self::email(...), $keys))->delete();
    }

    protected function createUser(string $key, string $name, InterfaceLocale $locale, Locale $contentLocale): User
    {
        $user = new User([
            'name' => $name,
            'email' => self::email($key),
            'password' => $this->hashedPassword ??= Hash::make('password'),
            'locale' => $locale,
            'content_locale' => $contentLocale,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->communityUsers[$key] = $user;
    }

    /**
     * A community user, possibly created by another seeder.
     */
    protected function user(string $key): User
    {
        return $this->communityUsers[$key] ??= User::query()->where('email', self::email($key))->firstOrFail();
    }

    /**
     * Creates a group with the words of its author, then those of its contributors, and dates them.
     *
     * @param  WordGroupSpec  $spec
     */
    protected function createWordGroup(string $name, Locale $language, array $spec): WordGroup
    {
        $author = $this->user($spec['author']);
        $createdAt = now()->subDays($spec['days_ago'] + self::CREATION_LEAD_DAYS);
        $contributedAt = now()->subDays($spec['days_ago']);

        $wordGroup = new WordGroup([
            'name' => $name,
            'language' => $language,
            'visibility' => $spec['visibility'],
            'accepts_contributions' => $spec['open'],
            'contributions_members_only' => $spec['members_only'] ?? false,
        ]);
        $wordGroup->creator()->associate($author);
        $wordGroup->save();

        $this->addWords($wordGroup, $spec['words'], $author, $createdAt);
        foreach ($spec['contributions'] ?? [] as $contributorKey => $words) {
            $this->addWords($wordGroup, $words, $this->user($contributorKey), $contributedAt);
        }
        $this->date($wordGroup, $createdAt, $contributedAt);

        return $wordGroup;
    }

    /**
     * Creates a collection with the groups of its author, then those added by its contributors, and dates them.
     *
     * @param  GroupCollectionSpec  $spec
     */
    protected function createGroupCollection(string $name, Locale $language, array $spec): GroupCollection
    {
        $author = $this->user($spec['author']);
        $createdAt = now()->subDays($spec['days_ago'] + self::CREATION_LEAD_DAYS);
        $contributedAt = now()->subDays($spec['days_ago']);

        $groupCollection = new GroupCollection([
            'name' => $name,
            'language' => $language,
            'visibility' => $spec['visibility'],
            'accepts_contributions' => $spec['open'],
            'contributions_members_only' => $spec['members_only'] ?? false,
        ]);
        $groupCollection->creator()->associate($author);
        $groupCollection->save();

        $this->addWordGroups($groupCollection, $spec['groups'], $author, $createdAt);
        foreach ($spec['contributions'] ?? [] as $contributorKey => $wordGroupNames) {
            $this->addWordGroups($groupCollection, $wordGroupNames, $this->user($contributorKey), $contributedAt);
        }
        $this->date($groupCollection, $createdAt, $contributedAt);

        return $groupCollection;
    }

    /**
     * A seeded group, known by its name in its language.
     */
    protected function wordGroup(string $name, Locale $language): WordGroup
    {
        return WordGroup::query()->inLanguage($language)->where('name', $name)->firstOrFail();
    }

    /**
     * A seeded collection, known by its name in its language.
     */
    protected function groupCollection(string $name, Locale $language): GroupCollection
    {
        return GroupCollection::query()->inLanguage($language)->where('name', $name)->firstOrFail();
    }

    /**
     * Has the given users favorite the item, without notifying its creator.
     *
     * @param  list<string>  $keys
     */
    protected function favoriteBy(WordGroup|GroupCollection $item, array $keys): void
    {
        $item->favoritedBy()->attach(array_map(fn (string $key): string => $this->user($key)->getKey(), $keys));
    }

    /**
     * Inserts the words at once, without touching the group.
     *
     * @param  list<string>  $names
     */
    protected function addWords(WordGroup $wordGroup, array $names, User $author, Carbon $addedAt): void
    {
        Word::query()->insert(array_map(fn (string $name): array => [
            'id' => (new Word)->newUniqueId(),
            'name' => $name,
            'word_group_id' => $wordGroup->getKey(),
            'created_by' => $author->getKey(),
            'created_at' => $addedAt,
            'updated_at' => $addedAt,
        ], $names));
    }

    /**
     * @param  list<string>  $wordGroupNames
     */
    protected function addWordGroups(GroupCollection $groupCollection, array $wordGroupNames, User $addedBy, Carbon $addedAt): void
    {
        $wordGroupIds = array_map(fn (string $name): string => $this->wordGroup($name, $groupCollection->language)->getKey(), $wordGroupNames);
        $groupCollection->wordGroups()->attach($wordGroupIds, ['added_by' => $addedBy->getKey()]);
        DB::table('groups_collections')
            ->where('group_collection_id', $groupCollection->getKey())
            ->whereIn('word_group_id', $wordGroupIds)
            ->update(['created_at' => $addedAt, 'updated_at' => $addedAt]);
    }

    /**
     * Sets the dates of the item, which adding words or groups moved to now.
     */
    private function date(WordGroup|GroupCollection $item, Carbon $createdAt, Carbon $updatedAt): void
    {
        $item->newQuery()->whereKey($item->getKey())->toBase()->update(['created_at' => $createdAt, 'updated_at' => $updatedAt]);
    }
}
