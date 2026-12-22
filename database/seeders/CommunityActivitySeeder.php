<?php

namespace Database\Seeders;

use App\Enums\GameReminderTime;
use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\Role;
use App\Enums\ShareType;
use App\Enums\Visibility;
use App\Enums\WordVote;
use App\Events\GamePlayUpdated;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\GroupCollection;
use App\Models\WordGroup;
use App\Notifications\Games\GameOrganizerTransferred;
use App\Notifications\Games\GameResults;
use Database\Seeders\Concerns\SeedsCommunity;
use DateTimeInterface;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

/**
 * Brings the seeded community to life, after it: the demo account (test@example.com, password "password") with its
 * own lists, the sharing of private items and of items open to their members only (partial and full members), access
 * requests pending, accepted and refused, votes (some words scored low enough to be left out of the export), renamed
 * words, favorites, and games (organized, played, opening, rescheduled, private, deleted). Everything goes through
 * the models, so the notifications of the app are stored as they would be: the demo account gets some of each type.
 *
 * It can run again: it first deletes the demo account.
 */
class CommunityActivitySeeder extends Seeder
{
    use SeedsCommunity;
    use WithoutModelEvents;

    /**
     * The demo account's groups.
     *
     * @var array<string, array{author: string, visibility: Visibility, open: bool, members_only?: bool, days_ago: int, words: list<string>, contributions?: array<string, list<string>>}>
     */
    private const array TEST_WORD_GROUPS = [
        'Beach holiday' => [
            'author' => 'test', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 2,
            'words' => ['beach', 'sand', 'seashell', 'parasol', 'beach towel', 'swimsuit', 'sunglasses', 'sandcastle', 'seagull', 'wave', 'lighthouse', 'boat', 'ice cream', 'spade', 'bucket', 'snorkel'],
            'contributions' => ['emma' => ['sunscreen', 'flip-flops'], 'oliver' => ['inflatable ring']],
        ],
        'Famous people' => [
            'author' => 'test', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 4,
            'words' => ['Napoleon', 'Cleopatra', 'Julius Caesar', 'Joan of Arc', 'Mozart', 'Einstein', 'Picasso', 'Marie Curie', 'Gandhi', 'Charlie Chaplin', 'Leonardo da Vinci', 'Christopher Columbus', 'Elvis Presley', 'Shakespeare'],
        ],
        'Toys' => [
            'author' => 'test', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 6,
            'words' => ['teddy bear', 'kite', 'yo-yo', 'spinning top', 'doll', 'marbles', 'jump rope', 'rubber duck', 'toy car', 'building blocks', 'rocking horse', 'puppet'],
        ],
        'Space' => [
            'author' => 'test', 'visibility' => Visibility::Public, 'open' => true, 'members_only' => true, 'days_ago' => 9,
            'words' => ['rocket', 'astronaut', 'planet', 'moon', 'star', 'comet', 'satellite', 'galaxy', 'telescope', 'alien', 'UFO', 'black hole', 'space station', 'meteor', 'Mars', 'Saturn'],
        ],
    ];

    /**
     * Votes by group and word: the users voting up, then those voting down.
     *
     * @var array<string, array<string, array{list<string>, list<string>}>>
     */
    private const array VOTES = [
        'Beach holiday' => [
            'lighthouse' => [['emma', 'test'], []],
            'seagull' => [['oliver'], ['sophia']],
            'spade' => [[], ['emma', 'oliver']],
        ],
        'Tricky words' => [
            'echo' => [['emma', 'oliver'], []],
            'nostalgia' => [['amelia'], ['jack']],
            'irony' => [['jack'], ['emma', 'noah']],
            'inflation' => [[], ['oliver', 'sophia']],
            'democracy' => [[], ['emma', 'jack', 'noah', 'test']],
        ],
        'Movies' => [
            'Titanic' => [['emma', 'oliver', 'sophia', 'test'], []],
            'E.T.' => [['noah'], ['amelia']],
            'Godzilla' => [[], ['emma']],
        ],
        'Idioms' => [
            'piece of cake' => [['emma', 'noah', 'chloe'], []],
            'the elephant in the room' => [[], ['jack', 'amelia']],
        ],
    ];

    public function run(): void
    {
        // The notifications are queued: sending them at once stores them without a queue worker.
        config(['queue.default' => 'sync']);
        // Nobody watches a seeding: announcing its notifications would need Reverb running, else the seeding fails.
        config(['broadcasting.default' => 'null']);

        $this->deleteUsers(['test']);
        $this->createUser('test', 'Test User', InterfaceLocale::En)->forceFill(['role' => Role::Admin])->save();
        foreach (self::TEST_WORD_GROUPS as $name => $spec) {
            $this->createWordGroup($name, Locale::En, $spec);
        }
        $this->createGroupCollection('Friday night', Locale::En, [
            'author' => 'test', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 1,
            'groups' => ['Beach holiday', 'Famous people', 'Video games', 'Idioms'],
        ]);

        $this->seedCommunitySharing();
        $this->seedTestAccountSharing();
        $this->seedVotes();
        $this->seedRenamings();
        $this->seedFavorites();
        $this->seedGames();
    }

    /**
     * Private items and items open to their members only, shared between users of the community.
     */
    private function seedCommunitySharing(): void
    {
        $secretSanta = $this->wordGroup('Secret Santa ideas', Locale::En);
        $this->share($secretSanta, 'amelia');
        $this->share($secretSanta, 'emma', ShareType::Full);
        $this->contribute($secretSanta, 'amelia', ['gift card']);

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
        $famousPeople = $this->wordGroup('Famous people', Locale::En);
        $this->share($famousPeople, 'oliver');
        $this->share($famousPeople, 'sophia', ShareType::Full);
        $this->contribute($famousPeople, 'oliver', ['Frida Kahlo', 'Coco Chanel']);
        $famousPeople->requestAccess($this->user('jack'));

        $space = $this->wordGroup('Space', Locale::En);
        $this->share($space, 'emma');
        $this->contribute($space, 'emma', ['Milky Way']);
        $space->requestAccess($this->user('oliver'));

        $fridayNight = $this->groupCollection('Friday night', Locale::En);
        $this->share($fridayNight, 'emma');
        $this->addWordGroups($fridayNight, ['Ocean life'], $this->user('emma'), $fridayNight->updated_at);
        $fridayNight->requestAccess($this->user('amelia'));

        $secretSanta = $this->wordGroup('Secret Santa ideas', Locale::En);
        $this->share($secretSanta, 'test');
        $secretSanta->changeShareType($this->user('test'), ShareType::Full);
        $this->contribute($secretSanta, 'test', ['photo frame']);

        $quizLeague = $this->groupCollection('Quiz league', Locale::En);
        $this->share($quizLeague, 'test');
        $this->addWordGroups($quizLeague, ['Space'], $this->user('test'), $quizLeague->updated_at);

        $drafts = $this->groupCollection('Drafts', Locale::En);
        $drafts->refuseAccessRequest($drafts->requestAccess($this->user('test')));

        $this->wordGroup('My drafts', Locale::En)->requestAccess($this->user('test'));
    }

    private function seedVotes(): void
    {
        foreach (self::VOTES as $wordGroupName => $votes) {
            $words = $this->wordGroup($wordGroupName, Locale::En)->words()->get()->keyBy('name');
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
            ['Famous people', 'Einstein', 'Albert Einstein', 'sophia'],
            ['Farm animals', 'barn cat', 'cat', 'emma'],
            ['Ocean life', 'orca', 'killer whale', 'emma'],
            ['Board games', 'card shuffle', 'shuffle', 'sophia'],
        ];
        foreach ($renamings as [$wordGroupName, $from, $to, $key]) {
            $wordGroup = $this->wordGroup($wordGroupName, Locale::En);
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
            $this->wordGroup('Landmarks', Locale::En),
            $this->wordGroup('Fantasy', Locale::En),
            $this->wordGroup('Movies', Locale::En),
            $this->wordGroup('Secret Santa ideas', Locale::En),
            $this->groupCollection('Party night', Locale::En),
            $this->groupCollection('Family game night', Locale::En),
        ];
        foreach ($favorites as $item) {
            $item->addToFavoritesOf($this->user('test'));
        }

        $beachHoliday = $this->wordGroup('Beach holiday', Locale::En);
        foreach (['emma', 'oliver', 'sophia', 'jack'] as $key) {
            $beachHoliday->addToFavoritesOf($this->user($key));
        }
    }

    /**
     * Games the demo account organizes or plays, each telling it something: registrations to its game, a link
     * published, the room of a game on Gribouille opened, a game rescheduled, a private game shared with it through its
     * link, one deleted, a reminder, the results of a game played on Gribouille, and its own games: one full, one whose
     * link is missing and which goes past its estimated end.
     */
    private function seedGames(): void
    {
        $test = $this->user('test');

        $beachHoliday = $this->plan('Summer evening', [$this->wordGroup('Beach holiday', Locale::En)], 'test', now()->addDays(3)->setTime(19, 0), 'Europe/London');
        foreach (['emma', 'oliver', 'sophia'] as $key) {
            $beachHoliday->register($this->user($key));
        }

        $movies = $this->plan('Movie night', [$this->wordGroup('Movies', Locale::En)], 'jack', now()->addMinutes(10), 'America/New_York');
        $movies->register($test);

        $space = $this->plan('Space doodles', [$this->wordGroup('Space', Locale::En)], 'oliver', now()->addMinutes(15), 'Europe/London');
        $space->update(['shows_word_group' => true]);
        $space->register($test);
        // Opened without telling a WebSocket server, which may not run while seeding.
        Event::fakeFor(fn (): GamePlay => GamePlay::open($space), [GamePlayUpdated::class]);

        $farm = $this->plan('On the farm', [$this->wordGroup('Farm animals', Locale::En)], 'emma', now()->addDays(2)->setTime(18, 0), 'Europe/London');
        $farm->register($test, GameReminderTime::Day);
        $farm->reschedule([
            ...$this->gameAttributes(now()->addDays(9)->setTime(18, 0), 'Europe/London'),
            'title' => $farm->title,
            'visibility' => $farm->visibility,
        ]);

        $this->share($this->wordGroup('Toys', Locale::En), 'jack');
        $toys = $this->plan('Toys and games', [$this->wordGroup('Toys', Locale::En), $this->wordGroup('Board games', Locale::En)], 'jack', now()->addDays(5)->setTime(20, 0), 'America/New_York', Visibility::Private);
        $toys->grantAccessByLink($test);

        $fantasy = $this->plan('Dragons and wizards', [$this->wordGroup('Fantasy', Locale::En)], 'noah', now()->addDays(4)->setTime(21, 0), 'Europe/London');
        $fantasy->register($test);
        $fantasy->notifyDeletion($this->user('noah'));
        $fantasy->delete();

        $movies = $this->wordGroup('Movies', Locale::En);
        $test->gameAlerts()->create([
            'language' => Locale::En,
            'name' => 'Movie nights',
            'filters' => ['word_groups' => [$movies->getKey()]],
            'timezone' => 'Europe/London',
            'utc_offset' => 0,
            'is_active' => true,
        ]);

        $this->plan('Quick movie quiz', [$movies], 'emma', now()->addMinutes(50), 'Europe/London')
            ->register($test);
        Artisan::call('games:send-reminders');

        $this->plan('Afternoon sketches', [$this->wordGroup('Farm animals', Locale::En)], 'test', now()->subMinutes(90), 'Europe/London')
            ->register($this->user('emma'));
        Artisan::call('games:send-overtime-notices');
        Artisan::call('games:send-reminders');

        $duo = $this->plan('Drawing duel', [$this->wordGroup('Movies', Locale::En)], 'test', now()->addDays(6)->setTime(20, 0), 'Europe/London');
        $duo->forceFill(['capacity' => 2])->save();
        $duo->register($this->user('jack'));

        $quiz = $this->plan('Lunch quiz', [$this->wordGroup('Movies', Locale::En)], 'emma', now()->subHour(), 'Europe/London');
        $quiz->register($test);
        $quiz->end();
        $test->notify(new GameResults($quiz));
        $test->notify(new GameOrganizerTransferred($quiz, $this->user('emma')));
    }

    /**
     * A game of an hour for eight players on these groups, in English, organized by the user.
     *
     * @param  list<WordGroup>  $wordGroups
     */
    private function plan(string $title, array $wordGroups, string $key, DateTimeInterface $scheduledAt, string $timezone, Visibility $visibility = Visibility::Public): Game
    {
        return Game::plan($this->user($key), Locale::En, array_map(fn (WordGroup $wordGroup): string => $wordGroup->getKey(), $wordGroups), [
            ...$this->gameAttributes($scheduledAt, $timezone),
            'title' => $title,
            'visibility' => $visibility,
        ]);
    }

    /**
     * @return array{scheduled_at: DateTimeInterface, ends_at: DateTimeInterface, timezone: string, capacity: int, description: ?string}
     */
    private function gameAttributes(DateTimeInterface $scheduledAt, string $timezone): array
    {
        $scheduledAt = now()->setTimestamp($scheduledAt->getTimestamp())->startOfMinute();

        return [
            'scheduled_at' => $scheduledAt,
            'ends_at' => $scheduledAt->copy()->addHour(),
            'timezone' => $timezone,
            'capacity' => 8,
            'description' => null,
        ];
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
