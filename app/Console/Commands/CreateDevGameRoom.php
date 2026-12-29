<?php

namespace App\Console\Commands;

use App\Enums\GameMode;
use App\Enums\GameTeam;
use App\Enums\Locale;
use App\Enums\Visibility;
use App\Models\Game;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\WordGroup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

#[Signature('games:dev-room {mode=intercept : Game mode (guessing, telephone, impostor, intercept, mimic, spygrid)} {--players=4 : Number of players to register} {--language= : Word language (en, fr, de, zh)} {--launch : Mark players present and launch immediately} {--containers= : Comma-separated Firefox container names (defaults to Player 1, Player 2, ...)}')]
#[Description('Create an open local game room with seeded players and print one-click login links')]
class CreateDevGameRoom extends Command
{
    /**
     * @var list<string>
     */
    private const array PREFERRED_EMAILS = [
        'test@example.com',
        'emma@example.com',
        'oliver@example.com',
        'sophia@example.com',
        'jack@example.com',
        'amelia@example.com',
        'noah@example.com',
        'chloe@example.com',
    ];

    /**
     * @var list<string>
     */
    private const array CONTAINER_COLORS = [
        'blue',
        'green',
        'orange',
        'purple',
        'pink',
        'turquoise',
        'yellow',
        'red',
    ];

    private const string CONTAINER_ICON = 'circle';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->error('This command can only be run in the local environment.');

            return self::FAILURE;
        }

        $modeRaw = (string) $this->argument('mode');
        $mode = GameMode::tryFrom($modeRaw);
        if ($mode === null) {
            $validModes = implode(', ', array_map(fn (GameMode $m): string => $m->value, GameMode::cases()));
            $this->error("Invalid game mode [{$modeRaw}]. Valid modes: {$validModes}.");

            return self::FAILURE;
        }

        $playerCount = (int) $this->option('players');
        if ($playerCount < $mode->minPlayers()) {
            $this->error("Mode [{$mode->value}] requires at least {$mode->minPlayers()} players.");

            return self::FAILURE;
        }

        $players = $this->selectPlayers($playerCount);
        if ($players->count() < $playerCount) {
            $this->error("Found only {$players->count()} verified user(s), need {$playerCount}. Run: vendor/bin/sail artisan db:seed");

            return self::FAILURE;
        }

        $resolved = $this->selectWordGroups($this->option('language'));
        if ($resolved === null) {
            return self::FAILURE;
        }

        /** @var Locale $language */
        /** @var Collection<int, WordGroup> $wordGroups */
        /** @var int $totalWords */
        [$language, $wordGroups, $totalWords] = $resolved;

        /** @var User $organizer */
        $organizer = $players->first();

        $game = new Game([
            'title' => "Dev {$mode->value} (".now()->format('H:i').')',
            'visibility' => Visibility::Public,
            'mode' => $mode,
            'scheduled_at' => now()->subMinute(),
            'ends_at' => now()->addHours(2),
            'timezone' => 'Europe/Paris',
            'capacity' => max(8, $players->count()),
            'score_threshold' => Game::MAX_SCORE_THRESHOLD,
        ]);
        $game->forceFill([
            'organizer_id' => $organizer->id,
            'language' => $language,
        ])->save();

        $game->wordGroups()->attach($wordGroups->pluck('id')->all());
        foreach ($players as $player) {
            $game->players()->attach($player->id, ['reminder' => Game::DEFAULT_REMINDER]);
        }

        $play = GamePlay::open($game);
        if ($this->option('launch')) {
            foreach ($players as $index => $player) {
                $play->markPresent($player);
                if ($mode === GameMode::Intercept || $mode === GameMode::Spygrid) {
                    $team = $index % 2 === 0 ? GameTeam::A : GameTeam::B;
                    $play->chooseInterceptTeam($player, $team);
                }
            }
            $play->launchByOrganizer();
            $play->refresh();
        }

        $baseUrl = rtrim((string) config('app.url'), '/');

        $this->newLine();
        $this->info("Dev game created: {$game->title}");
        $this->line("  ID:       {$game->id}");
        $this->line("  Mode:     {$mode->value}");
        $this->line("  Language: {$language->value} ({$totalWords} words across {$wordGroups->count()} group(s))");
        $this->line("  Status:   {$play->status->value}");
        $this->newLine();
        $this->info('One-click login links (open one per Firefox Container):');

        $containers = $this->resolveContainerNames($players->count());
        $firefoxEntries = [];

        foreach ($players as $index => $player) {
            $tag = $index === 0 ? ' — organizer' : '';
            $label = "{$player->name}{$tag} [{$containers[$index]}]";
            $url = "{$baseUrl}/dev/login/{$player->email}?redirect=/games/{$game->id}/play";
            $containerUri = $this->buildContainerUri($containers[$index], $index, $url);
            $firefoxEntries[] = [
                'label' => $label,
                'command' => $this->formatFirefoxCommand($containerUri),
            ];
            $this->line("  {$label}:");
            $this->line("    {$url}");
        }

        $this->newLine();
        $this->info('Firefox commands (open one by one — requires the "Open external links in a container" add-on):');

        foreach ($firefoxEntries as $index => $entry) {
            if ($index > 0) {
                $this->newLine();
            }
            $this->line("  {$entry['label']}:");
            $this->line("    {$entry['command']}");
        }

        $this->newLine();
        $this->line("  Watch URL: {$baseUrl}/games/{$game->id}/watch");
        $this->line("  Freeze:    vendor/bin/sail artisan games:freeze {$game->id}");
        $this->line("  Add time:  vendor/bin/sail artisan games:add-time {$game->id} 60");
        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, User>
     */
    private function selectPlayers(int $count): Collection
    {
        $preferred = User::query()
            ->whereNotNull('email_verified_at')
            ->whereIn('email', self::PREFERRED_EMAILS)
            ->get()
            ->sortBy(fn (User $user): int => array_search($user->email, self::PREFERRED_EMAILS, true))
            ->values();

        if ($preferred->count() >= $count) {
            return $preferred->take($count)->values();
        }

        $others = User::query()
            ->whereNotNull('email_verified_at')
            ->whereNotIn('id', $preferred->modelKeys())
            ->orderBy('created_at')
            ->take($count - $preferred->count())
            ->get();

        return $preferred->concat($others)->values();
    }

    /**
     * @return array{Locale, Collection<int, WordGroup>, int}|null
     */
    private function selectWordGroups(mixed $languageOption): ?array
    {
        if ($languageOption !== null && $languageOption !== '') {
            $language = Locale::tryFrom((string) $languageOption);
            if ($language === null) {
                $valid = implode(', ', array_map(fn (Locale $l): string => $l->value, Locale::cases()));
                $this->error("Invalid language [{$languageOption}]. Valid languages: {$valid}.");

                return null;
            }
        } else {
            $language = null;
            $bestTotal = 0;
            foreach (Locale::cases() as $candidate) {
                $total = WordGroup::query()
                    ->where('visibility', Visibility::Public)
                    ->where('language', $candidate)
                    ->withCount('words')
                    ->get()
                    ->sum('words_count');
                if ($total > $bestTotal) {
                    $bestTotal = (int) $total;
                    $language = $candidate;
                }
            }

            if ($language === null || $bestTotal === 0) {
                $this->error('No public word groups with words found. Run: vendor/bin/sail artisan db:seed');

                return null;
            }
        }

        $groups = WordGroup::query()
            ->where('visibility', Visibility::Public)
            ->where('language', $language)
            ->withCount('words')
            ->having('words_count', '>', 0)
            ->orderByDesc('words_count')
            ->get();

        if ($groups->isEmpty()) {
            $this->error("No public word groups with words found for language [{$language->value}].");

            return null;
        }

        $selected = collect();
        $totalWords = 0;
        foreach ($groups as $group) {
            $selected->push($group);
            $totalWords += (int) $group->words_count;
            if ($totalWords >= 35) {
                break;
            }
        }

        return [$language, $selected, $totalWords];
    }

    /**
     * @return list<string>
     */
    private function resolveContainerNames(int $count): array
    {
        $raw = (string) ($this->option('containers') ?? '');
        $custom = array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn (string $name): bool => $name !== '',
        ));

        $names = [];
        for ($i = 0; $i < $count; $i++) {
            $names[] = $custom[$i] ?? 'Player '.($i + 1);
        }

        return $names;
    }

    private function buildContainerUri(string $containerName, int $index, string $url): string
    {
        $color = self::CONTAINER_COLORS[$index % count(self::CONTAINER_COLORS)];

        return 'ext+container:'.http_build_query([
            'name' => $containerName,
            'color' => $color,
            'icon' => self::CONTAINER_ICON,
            'url' => $url,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function formatFirefoxCommand(string $containerUri): string
    {
        return 'firefox --new-window '.escapeshellarg($containerUri).' &';
    }
}
