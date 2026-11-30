<?php

namespace Database\Seeders;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use Database\Seeders\Concerns\SeedsCommunity;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Seeds the community of one content language: users sharing themed groups and collections, so that the
 * Explorer has something to discover: groups of various sizes, update dates spread over a few months, favorites
 * unevenly spread so that the popularity sort is meaningful, and contributions: words and groups added by other
 * users, including to items closed since (the contributions are kept). A group or a collection may be created by
 * a user of another community (a bilingual one), seeded before.
 *
 * It can run again: it first deletes its users, which deletes everything they created.
 *
 * @phpstan-import-type WordGroupSpec from SeedsCommunity
 * @phpstan-import-type GroupCollectionSpec from SeedsCommunity
 */
abstract class CommunitySeeder extends Seeder
{
    use SeedsCommunity;
    use WithoutModelEvents;

    abstract protected function language(): Locale;

    /**
     * The users of the community, by key, in the order they favorite items.
     *
     * @return array<string, array{name: string, locale: InterfaceLocale}>
     */
    abstract protected function users(): array;

    /**
     * Groups by name, each favorited by the given number of users of the community.
     *
     * @return array<string, WordGroupSpec&array{favorites: int}>
     */
    abstract protected function wordGroups(): array;

    /**
     * Collections by name, each favorited by the given number of users of the community.
     *
     * @return array<string, GroupCollectionSpec&array{favorites: int}>
     */
    abstract protected function groupCollections(): array;

    public function run(): void
    {
        $this->deleteUsers(array_keys($this->users()));
        foreach ($this->users() as $key => $user) {
            $this->createUser($key, $user['name'], $user['locale'], $this->language());
        }

        foreach ($this->wordGroups() as $name => $spec) {
            $wordGroup = $this->createWordGroup($name, $this->language(), $spec);
            $this->favoriteBy($wordGroup, $this->favoritingUsers($spec['author'], $spec['favorites']));
        }

        foreach ($this->groupCollections() as $name => $spec) {
            $groupCollection = $this->createGroupCollection($name, $this->language(), $spec);
            $this->favoriteBy($groupCollection, $this->favoritingUsers($spec['author'], $spec['favorites']));
        }
    }

    /**
     * The first users of the community, other than the author.
     *
     * @return list<string>
     */
    private function favoritingUsers(string $authorKey, int $count): array
    {
        $keys = array_values(array_diff(array_keys($this->users()), [$authorKey]));

        return array_slice($keys, 0, $count);
    }
}
