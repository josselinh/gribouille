<?php

namespace Database\Seeders;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\ShareType;
use App\Enums\Visibility;
use App\Enums\WordVote;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use Database\Seeders\Concerns\SeedsCommunity;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Brings the seeded communities to life, after them: the demo account (test@example.com, password "password",
 * French interface) with its own lists in French and English, the sharing of private items and of items open to
 * their members only (partial and full members), access requests pending, accepted and refused, votes (some words
 * scored low enough to be left out of the export), renamed words, and favorites. Everything goes through the
 * models, so the notifications of the app are stored as they would be: the demo account gets some of each type.
 *
 * It can run again: it first deletes the demo account.
 */
class CommunityActivitySeeder extends Seeder
{
    use SeedsCommunity;
    use WithoutModelEvents;

    /**
     * The demo account's groups, in their language.
     *
     * @var array<string, array{language: Locale, author: string, visibility: Visibility, open: bool, members_only?: bool, days_ago: int, words: list<string>, contributions?: array<string, list<string>>}>
     */
    private const array TEST_WORD_GROUPS = [
        'Vacances à la mer' => [
            'language' => Locale::Fr, 'author' => 'test', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 2,
            'words' => ['plage', 'sable', 'coquillage', 'parasol', 'serviette de plage', 'maillot de bain', 'lunettes de soleil', 'château de sable', 'mouette', 'vague', 'phare', 'bateau', 'glace', 'pelle', 'seau', 'masque de plongée'],
            'contributions' => ['camille' => ['crème solaire', 'tongs'], 'hugo' => ['bouée']],
        ],
        'Personnages célèbres' => [
            'language' => Locale::Fr, 'author' => 'test', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 4,
            'words' => ['Napoléon', 'Cléopâtre', 'Jules César', 'Jeanne d\'Arc', 'Mozart', 'Einstein', 'Picasso', 'Marie Curie', 'Gandhi', 'Charlie Chaplin', 'Léonard de Vinci', 'Christophe Colomb', 'Elvis Presley', 'Molière'],
        ],
        'Space' => [
            'language' => Locale::En, 'author' => 'test', 'visibility' => Visibility::Public, 'open' => true, 'members_only' => true, 'days_ago' => 9,
            'words' => ['rocket', 'astronaut', 'planet', 'moon', 'star', 'comet', 'satellite', 'galaxy', 'telescope', 'alien', 'UFO', 'black hole', 'space station', 'meteor', 'Mars', 'Saturn'],
        ],
    ];

    /**
     * Votes by group (in its language) and word: the users voting up, then those voting down.
     *
     * @var list<array{Locale, string, array<string, array{list<string>, list<string>}>}>
     */
    private const array VOTES = [
        [Locale::Fr, 'Animaux sauvages', [
            'ornithorynque' => [['camille', 'lea', 'test'], []],
            'flamant rose' => [['ines', 'test'], ['theo']],
            'pieuvre' => [['hugo'], []],
        ]],
        [Locale::Fr, 'Expressions françaises', [
            'coup de foudre' => [['camille', 'hugo', 'lea', 'test'], []],
            'tirer les vers du nez' => [['lea'], ['nathan', 'ines']],
            'en faire un fromage' => [[], ['camille', 'hugo', 'test']],
        ]],
        [Locale::Fr, 'Pays et monuments', [
            'tour Eiffel' => [['camille', 'hugo', 'ines'], []],
            'Christ Rédempteur' => [[], ['camille', 'theo']],
        ]],
        [Locale::Fr, 'Vacances à la mer', [
            'phare' => [['camille', 'test'], []],
            'mouette' => [['hugo'], ['lea']],
            'pelle' => [[], ['camille', 'hugo']],
        ]],
        [Locale::En, 'Tricky words', [
            'echo' => [['emma', 'oliver'], []],
            'nostalgia' => [['amelia'], ['jack']],
            'irony' => [['jack'], ['emma', 'noah']],
            'inflation' => [[], ['oliver', 'sophia']],
            'democracy' => [[], ['emma', 'jack', 'noah', 'test']],
        ]],
        [Locale::En, 'Movies', [
            'Titanic' => [['emma', 'oliver', 'sophia', 'test'], []],
            'E.T.' => [['noah'], ['amelia']],
            'Godzilla' => [[], ['emma']],
        ]],
        [Locale::En, 'Idioms', [
            'piece of cake' => [['emma', 'noah', 'chloe'], []],
            'the elephant in the room' => [[], ['jack', 'amelia']],
        ]],
        [Locale::De, 'Tiere', [
            'Eichhörnchen' => [['lukas', 'mia'], []],
        ]],
    ];

    public function run(): void
    {
        // The notifications are queued: sending them at once stores them without a queue worker.
        config(['queue.default' => 'sync']);

        $this->deleteUsers(['test']);
        $this->createUser('test', 'Test User', InterfaceLocale::Fr, Locale::Fr);
        foreach (self::TEST_WORD_GROUPS as $name => $spec) {
            $this->createWordGroup($name, $spec['language'], $spec);
        }
        $this->createGroupCollection('Soirée du vendredi', Locale::Fr, [
            'author' => 'test', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 1,
            'groups' => ['Vacances à la mer', 'Personnages célèbres', 'Jeux vidéo', 'Expressions françaises'],
        ]);

        $this->seedCommunitySharing();
        $this->seedTestAccountSharing();
        $this->seedVotes();
        $this->seedRenamings();
        $this->seedFavorites();
    }

    /**
     * Private items and items open to their members only, shared between users of the communities.
     */
    private function seedCommunitySharing(): void
    {
        $partyGroup = $this->wordGroup('Soirée entre amis', Locale::Fr);
        $this->share($partyGroup, 'lea');
        $this->share($partyGroup, 'nathan', ShareType::Full);
        $this->contribute($partyGroup, 'lea', ['crêpes party']);

        $superpowers = $this->wordGroup('Super-pouvoirs', Locale::Fr);
        $this->share($superpowers, 'theo');
        $this->contribute($superpowers, 'theo', ['invincibilité']);

        $this->share($this->wordGroup('Secret Santa ideas', Locale::En), 'amelia');

        $boardGames = $this->wordGroup('Board games', Locale::En);
        $this->share($boardGames, 'sophia', ShareType::Full);
        $this->contribute($boardGames, 'sophia', ['tic-tac-toe']);

        $quizLeague = $this->groupCollection('Quiz league', Locale::En);
        $this->share($quizLeague, 'emma');
        $this->addWordGroups($quizLeague, ['Fantasy'], $this->user('emma'), $quizLeague->updated_at);
    }

    /**
     * The demo account shares its lists, joins others', and waits for or was refused some.
     */
    private function seedTestAccountSharing(): void
    {
        $celebrities = $this->wordGroup('Personnages célèbres', Locale::Fr);
        $this->share($celebrities, 'hugo');
        $this->share($celebrities, 'ines', ShareType::Full);
        $this->contribute($celebrities, 'hugo', ['Victor Hugo', 'Coco Chanel']);
        $celebrities->requestAccess($this->user('theo'));

        $space = $this->wordGroup('Space', Locale::En);
        $this->share($space, 'emma');
        $this->contribute($space, 'emma', ['Milky Way']);
        $space->requestAccess($this->user('oliver'));

        $fridayNight = $this->groupCollection('Soirée du vendredi', Locale::Fr);
        $this->share($fridayNight, 'camille');
        $this->addWordGroups($fridayNight, ['Plats du monde'], $this->user('camille'), $fridayNight->updated_at);
        $fridayNight->requestAccess($this->user('lea'));

        $birthday = $this->wordGroup('Anniversaire de Lucie', Locale::Fr);
        $this->share($birthday, 'test');
        $birthday->changeShareType($this->user('test'), ShareType::Full);
        $this->contribute($birthday, 'test', ['appareil photo']);

        $quizLeague = $this->groupCollection('Quiz league', Locale::En);
        $this->share($quizLeague, 'test');
        $this->addWordGroups($quizLeague, ['Space'], $this->user('test'), $quizLeague->updated_at);

        $partyGroup = $this->wordGroup('Soirée entre amis', Locale::Fr);
        $partyGroup->refuseAccessRequest($partyGroup->requestAccess($this->user('test')));

        $this->wordGroup('Secret Santa ideas', Locale::En)->requestAccess($this->user('test'));
    }

    private function seedVotes(): void
    {
        foreach (self::VOTES as [$language, $wordGroupName, $votes]) {
            $words = $this->wordGroup($wordGroupName, $language)->words()->get()->keyBy('name');
            foreach ($votes as $wordName => [$upvoters, $downvoters]) {
                foreach ($upvoters as $key) {
                    $words[$wordName]->voteFor($this->user($key), WordVote::Up);
                }
                foreach ($downvoters as $key) {
                    $words[$wordName]->voteFor($this->user($key), WordVote::Down);
                }
            }
        }
    }

    /**
     * Words renamed by the creator of their group (theirs or a contributor's), or by a full member.
     */
    private function seedRenamings(): void
    {
        $renamings = [
            [Locale::Fr, 'Animaux sauvages', 'pingouin', 'manchot', 'camille'],
            [Locale::Fr, 'Animaux sauvages', 'lama', 'alpaga', 'camille'],
            [Locale::Fr, 'Personnages célèbres', 'Einstein', 'Albert Einstein', 'ines'],
            [Locale::En, 'Farm animals', 'barn cat', 'cat', 'emma'],
            [Locale::En, 'Ocean life', 'orca', 'killer whale', 'emma'],
            [Locale::En, 'Board games', 'card shuffle', 'shuffle', 'sophia'],
        ];
        foreach ($renamings as [$language, $wordGroupName, $from, $to, $key]) {
            $wordGroup = $this->wordGroup($wordGroupName, $language);
            $this->keepingDates($wordGroup, function () use ($wordGroup, $from, $to, $key): void {
                $word = $wordGroup->words()->where('name', $from)->firstOrFail();
                $word->renameBy($to, $this->user($key));
                $word->forceFill(['updated_at' => $wordGroup->updated_at])->saveQuietly();
            });
        }
    }

    /**
     * Favorites of the demo account, and of community users on its public group, which notify the creators.
     */
    private function seedFavorites(): void
    {
        $favorites = [
            $this->wordGroup('Animaux de la ferme', Locale::Fr),
            $this->wordGroup('Contes et légendes', Locale::Fr),
            $this->wordGroup('Movies', Locale::En),
            $this->wordGroup('Anniversaire de Lucie', Locale::Fr),
            $this->groupCollection('Partie en famille', Locale::Fr),
            $this->groupCollection('Family game night', Locale::En),
        ];
        foreach ($favorites as $item) {
            $item->addToFavoritesOf($this->user('test'));
        }

        $holidays = $this->wordGroup('Vacances à la mer', Locale::Fr);
        foreach (['camille', 'hugo', 'lea', 'emma'] as $key) {
            $holidays->addToFavoritesOf($this->user($key));
        }
    }

    /**
     * Gives the user access to the item through the share link, as its creator accepts their request.
     */
    private function share(WordGroup|GroupCollection $item, string $key, ShareType $shareType = ShareType::Partial): void
    {
        $item->acceptAccessRequest($item->requestAccess($this->user($key)), $shareType);
    }

    /**
     * Words added by a member, dated like the group's last update.
     *
     * @param  list<string>  $names
     */
    private function contribute(WordGroup $wordGroup, string $key, array $names): void
    {
        $this->keepingDates($wordGroup, fn () => $this->addWords($wordGroup, $names, $this->user($key), $wordGroup->updated_at));
    }

    /**
     * Runs the callback without moving the group's dates, which changing its words touches.
     */
    private function keepingDates(WordGroup $wordGroup, callable $callback): void
    {
        $dates = $wordGroup->only(['created_at', 'updated_at']);
        $callback();
        $wordGroup->newQuery()->whereKey($wordGroup->getKey())->toBase()->update($dates);
    }
}
