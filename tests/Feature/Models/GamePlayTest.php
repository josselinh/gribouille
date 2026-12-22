<?php

namespace Tests\Feature\Models;

use App\Enums\GameGuessingTurnEndReason;
use App\Enums\GamePlayEndReason;
use App\Enums\GamePlayStatus;
use App\Enums\GameStatus;
use App\Enums\GuessOutcome;
use App\Models\Game;
use App\Models\GameGuessingTurn;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use App\Notifications\Games\GameResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The play of the room of a game played on Gribouille: its words, its launch, its turns, its points and its end.
 */
class GamePlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_room_offers_the_words_of_all_groups_attached_to_the_game_as_the_rules_keep_them(): void
    {
        $organizer = User::factory()->create();
        $animals = WordGroup::factory()->public()->createdBy($organizer)->create(['name' => 'Animals']);
        $pets = WordGroup::factory()->public()->createdBy($organizer)->create(['name' => 'Pets']);
        $private = WordGroup::factory()->private()->create(['name' => 'Secret group']);
        $game = Game::factory()->onGribouille()->organizedBy($organizer)->on($animals, $pets, $private)->create(['score_threshold' => -1]);
        Word::factory()->for($animals)->create(['name' => 'Cat']);
        Word::factory()->for($pets)->create(['name' => 'cat']);
        Word::factory()->for($animals)->create(['name' => 'Dodo'])->voters()->attach(User::factory()->create(), ['value' => -1]);
        Word::factory()->for($private)->create(['name' => 'Secret']);

        $play = GamePlay::open($game);

        $words = $play->words()->get();
        $this->assertEqualsCanonicalizing(['cat', 'secret'], $words->map(fn ($word): string => mb_strtolower($word->name))->all());
        $this->assertContains($words->firstWhere('word_group_name', 'Animals')?->word_group_name ?? $words->firstWhere('word_group_name', 'Pets')?->word_group_name, ['Animals', 'Pets']);
        $this->assertTrue(GamePlay::open($game)->is($play));
    }

    public function test_the_play_launches_at_the_scheduled_time_when_the_organizer_is_absent(): void
    {
        $game = $this->gameWithWords(['apple'], startsIn: 2);
        $play = GamePlay::open($game);
        $player = $this->registeredPlayer($game);
        $other = $this->registeredPlayer($game);

        $play->markPresent($player);
        $this->assertNull($play->launches_at, 'A single player waits.');
        $play->markPresent($other);
        $launchesAt = $game->scheduled_at->copy();
        $this->assertTrue($play->launches_at->equalTo($launchesAt));

        while (now()->lt($launchesAt)) {
            $this->assertSame(GamePlayStatus::Lobby, $play->status);
            $this->travel(30)->seconds();
            $this->keepConnected($play, $player, $other);
        }

        $this->assertSame(GamePlayStatus::Playing, $play->status);
        $this->assertNull($play->launches_at);
    }

    public function test_the_end_of_a_play_launched_tells_its_players_in_the_app_that_its_results_are_there(): void
    {
        Notification::fake();
        $game = $this->gameWithWords(['apple']);
        $away = $this->registeredPlayer($game);
        [$play, $inRoom] = $this->launchedPlay($game);

        $play->finish(GamePlayEndReason::Organizer);

        foreach ([$away, $inRoom, $game->organizer] as $player) {
            Notification::assertSentToTimes($player, GameResults::class, 1);
        }
        Notification::assertSentTo($away, GameResults::class, fn ($notification, array $channels): bool => $channels === ['database']);
    }

    public function test_a_play_never_launched_tells_nothing_when_it_ends(): void
    {
        Notification::fake();
        $game = $this->gameWithWords(['apple']);
        $this->registeredPlayer($game);

        GamePlay::open($game)->finish(GamePlayEndReason::Organizer);

        Notification::assertNotSentTo($game->players, GameResults::class);
    }

    public function test_the_play_launches_five_minutes_after_start_when_the_organizer_is_present_and_stops_if_a_player_leaves(): void
    {
        $this->freezeSecond();
        $game = $this->gameWithWords(['apple'], startsIn: 2);
        $play = GamePlay::open($game);
        $player = $this->registeredPlayer($game);
        $other = $this->registeredPlayer($game);

        $this->keepConnected($play, $player, $other);
        $this->assertTrue($play->launches_at->equalTo($game->scheduled_at));

        $play->markPresent($game->organizer);
        $this->assertTrue(
            $play->launches_at->equalTo($game->scheduled_at->copy()->addMinutes(GamePlay::AUTOMATIC_START_MINUTES_AFTER)),
            'When the organizer is present, auto-launch moves to +5 minutes.',
        );

        $this->travel(GamePlay::AUTOMATIC_START_MINUTES_AFTER)->minutes();
        $this->keepConnected($play, $game->organizer, $player, $other);
        $this->assertSame(GamePlayStatus::Lobby, $play->status);

        $play->markAbsent($game->organizer);
        $play->markAbsent($other);
        $this->travel(GamePlay::LEAVING_GRACE_SECONDS + 1)->seconds();
        $this->keepConnected($play, $player);
        $this->assertNull($play->launches_at);
        $this->assertSame(GamePlayStatus::Lobby, $play->status);
    }

    public function test_the_organizer_launches_the_play_only_with_two_players_connected(): void
    {
        $game = $this->gameWithWords(['apple']);
        $play = GamePlay::open($game);
        $play->markPresent($game->organizer);

        $this->assertFalse($play->launchByOrganizer());

        $play->markPresent($this->registeredPlayer($game));
        $this->assertTrue($play->launchByOrganizer());
        $this->assertSame(GamePlayStatus::Playing, $play->status);
    }

    public function test_the_drawer_picks_among_the_words_offered_and_the_fastest_guess_scores_the_most(): void
    {
        $this->freezeSecond();
        $game = $this->gameWithWords(['Crème brûlée', 'apple', 'banana', 'cherry']);
        [$play, $guesser, $slowGuesser] = $this->launchedPlay($game, players: 2);
        $turn = $play->currentTurn();
        $this->assertCount(3, $turn->choices);

        $this->assertFalse($play->choose($guesser, $turn->choices[0]));
        $creme = $play->words()->where('name', 'Crème brûlée')->firstOrFail();
        if (! in_array($creme->id, $turn->choices, true)) {
            $turn->update(['choices' => [$creme->id]]);
        }
        $this->assertTrue($play->choose($game->organizer, $creme->id));

        $this->assertSame(['outcome' => GuessOutcome::Correct, 'points' => GamePlay::MAX_GUESS_POINTS, 'word' => 'Crème brûlée'], $play->say($guesser, 'creme-BRULEE'));
        $this->travel($play->turn_seconds / 2)->seconds();
        $this->assertSame(GuessOutcome::Correct, $play->say($slowGuesser, 'creme brulee')['outcome']);

        $turn = $play->currentTurn();
        $this->assertSame(GameGuessingTurnEndReason::AllGuessed, $turn->end_reason);
        $this->assertSame([500, 300], $turn->guessers->map(fn (User $user): int => $user->guess->points)->all());
        $this->assertSame(400, $turn->drawer_points);
        $this->assertSame(400, $play->participationOf($game->organizer)->score);
    }

    public function test_a_guess_one_letter_off_is_close_and_the_drawer_cannot_give_the_word_away(): void
    {
        $game = $this->gameWithWords(['giraffe']);
        [$play, $guesser] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->currentTurn()->choices[0]);

        $this->assertSame(['outcome' => GuessOutcome::Close], $play->say($guesser, 'girafe'));
        $this->assertSame(['outcome' => GuessOutcome::Withheld], $play->say($game->organizer, 'it is a Giraffe'));
        $this->assertSame(['outcome' => GuessOutcome::Sent], $play->say($guesser, 'a horse?'));
        $this->assertSame(['a horse?'], array_column($play->recentMessages(), 'text'));
    }

    public function test_letters_are_revealed_as_time_goes_by_always_leaving_one_hidden(): void
    {
        $this->freezeSecond();
        $game = $this->gameWithWords(['cat']);
        [$play, $player] = $this->launchedPlay($game, settings: ['revealed_letters' => 5]);
        $play->choose($game->organizer, $play->currentTurn()->choices[0]);
        $this->assertSame([null, null, null], $play->currentTurn()->hint());

        $this->travel($play->turn_seconds - 1)->seconds();
        $this->keepConnected($play, $game->organizer, $player);

        $hint = $play->currentTurn()->hint();
        $this->assertSame(2, count(array_filter($hint)));
        $this->assertContains(null, $hint);
    }

    public function test_a_turn_ends_when_its_time_runs_out_and_the_next_player_draws_after_the_pause(): void
    {
        $game = $this->gameWithWords(['apple', 'banana']);
        [$play, $player] = $this->launchedPlay($game);

        $this->travel($play->choosing_seconds)->seconds();
        $this->keepConnected($play, $game->organizer, $player);
        $this->assertTrue($play->currentTurn()->isDrawing(), 'A word was picked for the drawer.');

        $this->travel($play->turn_seconds)->seconds();
        $this->keepConnected($play, $game->organizer, $player);
        $this->assertSame(GameGuessingTurnEndReason::TimeUp, $play->currentTurn()->end_reason);

        $this->travel(GamePlay::PAUSE_SECONDS)->seconds();
        $this->keepConnected($play, $game->organizer, $player);
        $turn = $play->currentTurn();
        $this->assertSame(2, $turn->number);
        $this->assertTrue($turn->isDrawnBy($player));
    }

    public function test_a_room_asking_for_no_choice_starts_drawing_with_a_word_picked_at_random(): void
    {
        $game = $this->gameWithWords(['apple', 'banana']);
        [$play] = $this->launchedPlay($game, settings: ['word_choices' => 0]);

        $turn = $play->currentTurn();
        $this->assertTrue($turn->isDrawing());
        $this->assertContains($turn->word, ['apple', 'banana']);
        $this->assertCount(1, $turn->choices);
    }

    public function test_a_room_can_always_show_the_first_letter_of_the_word(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play] = $this->launchedPlay($game, settings: ['word_choices' => 0, 'revealed_letters' => 0, 'shows_first_letter' => true]);

        $this->assertSame(['a', null, null, null, null], $play->currentTurn()->hint());
    }

    public function test_the_first_letter_is_not_shown_when_the_word_has_a_single_letter(): void
    {
        $game = $this->gameWithWords(['a']);
        [$play] = $this->launchedPlay($game, settings: ['word_choices' => 0, 'shows_first_letter' => true]);

        $this->assertSame([null], $play->currentTurn()->hint());
    }

    public function test_the_words_offered_the_longest_ago_come_back_once_every_word_was_offered(): void
    {
        $game = $this->gameWithWords(['apple', 'banana']);
        [$play, $player] = $this->launchedPlay($game, settings: ['word_choices' => 1]);
        $first = $play->currentTurn()->choices;
        $this->endTurnAndWait($play, $game->organizer, $player);
        $second = $play->currentTurn()->choices;
        $this->endTurnAndWait($play, $game->organizer, $player);

        $this->assertNotSame($first, $second);
        $this->assertSame($first, $play->currentTurn()->choices);
    }

    public function test_the_turn_ends_some_seconds_after_the_drawer_leaves(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $guesser] = $this->launchedPlay($game, players: 2);

        $play->markAbsent($game->organizer);
        $this->assertNull($play->turns()->firstOrFail()->end_reason, 'The drawer may come back.');

        $this->travel(GamePlay::LEAVING_GRACE_SECONDS + 1)->seconds();
        $play->markPresent($guesser);

        $this->assertSame(GameGuessingTurnEndReason::DrawerLeft, $play->turns()->firstOrFail()->end_reason);
    }

    public function test_a_drawer_reloading_the_page_keeps_their_turn(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $guesser] = $this->launchedPlay($game, players: 2);

        $play->markAbsent($game->organizer);
        $play->markPresent($game->organizer);
        $this->travel(GamePlay::LEAVING_GRACE_SECONDS + 1)->seconds();
        $play->progress();

        $this->assertNull($play->turns()->firstOrFail()->end_reason);
    }

    public function test_the_play_ends_when_the_organizer_ends_it_forgetting_its_words_and_chat_but_keeping_the_ranking(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $play->say($player, 'hello');

        $play->finish(GamePlayEndReason::Organizer);

        $this->assertSame(GamePlayStatus::Ended, $play->status);
        $this->assertSame(GameGuessingTurnEndReason::PlayEnded, $play->currentTurn()->end_reason);
        $this->assertSame(0, $play->words()->count());
        $this->assertSame([], $play->recentMessages());
        $this->assertSame(2, $play->participants()->count());
    }

    public function test_the_play_ends_once_its_room_is_deserted_for_some_minutes_after_the_estimated_end(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);

        $this->travel(30)->minutes();
        $this->keepConnected($play, $player);
        $this->assertNull($play->deserted_since, 'Nothing ends the play before the estimated end.');

        $this->travelTo($game->ends_at);
        $this->keepConnected($play, $player);
        $this->assertNotNull($play->deserted_since);

        $this->travel(GamePlay::DESERTED_MINUTES)->minutes();
        $this->keepConnected($play, $player);

        $this->assertSame(GamePlayEndReason::Deserted, $play->end_reason);
        $this->assertSame(GameStatus::Past, $game->fresh()->status());
    }

    public function test_the_play_goes_on_after_the_estimated_end_while_the_organizer_or_two_players_are_there(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player, $other] = $this->launchedPlay($game, players: 2);

        $this->travelTo($game->ends_at->copy()->addHour());
        $this->keepConnected($play, $player, $other);
        $this->travel(GamePlay::DESERTED_MINUTES + 1)->minutes();
        $this->keepConnected($play, $player, $other);
        $this->assertFalse($play->isEnded(), 'Two players are there.');

        $play->markAbsent($other);
        $this->travel(GamePlay::LEAVING_GRACE_SECONDS + 1)->seconds();
        $this->keepConnected($play, $game->organizer, $player);
        $this->travel(GamePlay::DESERTED_MINUTES + 1)->minutes();
        $this->keepConnected($play, $game->organizer, $player);

        $this->assertFalse($play->isEnded(), 'The organizer is there.');
        $this->assertNull($play->deserted_since);
    }

    public function test_the_play_ends_with_its_game_some_hours_after_the_estimated_end_whoever_is_there(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);

        $this->travelTo($game->automaticEndAt());
        $this->keepConnected($play, $game->organizer, $player);

        $this->assertSame(GamePlayEndReason::TimeLimit, $play->end_reason);
    }

    public function test_cancelling_the_game_closes_its_room(): void
    {
        $game = $this->gameWithWords(['apple']);
        $play = GamePlay::open($game);

        $game->cancel();

        $this->assertTrue($play->fresh()->isEnded());
    }

    public function test_when_only_the_organizer_draws_only_they_draw_and_score_no_points(): void
    {
        $game = $this->gameWithWords(['apple', 'banana'], ['only_organizer_draws' => true]);
        $play = GamePlay::open($game);
        $guesser = $this->registeredPlayer($game);
        $other = $this->registeredPlayer($game);
        $play->markPresent($guesser);
        $play->markPresent($other);
        $this->assertFalse($play->canLaunch());
        $this->assertNull($play->launches_at);

        $play->markPresent($game->organizer);
        $this->assertTrue($play->canLaunch());
        $this->assertTrue($play->launchByOrganizer());

        $turn = $play->currentTurn();
        $this->assertTrue($turn->isDrawnBy($game->organizer));
        $play->choose($game->organizer, $turn->choices[0]);
        $word = (string) $play->currentTurn()->word;
        $play->say($guesser, $word);
        $play->say($other, $word);

        $endedTurn = $play->currentTurn();
        $this->assertSame(0, $endedTurn->drawer_points);
        $this->assertSame(0, $play->participationOf($game->organizer)->score);
        $this->assertGreaterThan(0, $play->participationOf($guesser)->score);

        $this->travel(GamePlay::PAUSE_SECONDS)->seconds();
        $this->keepConnected($play, $game->organizer, $guesser, $other);
        $this->assertSame(2, $play->currentTurn()->number);
        $this->assertTrue($play->currentTurn()->isDrawnBy($game->organizer));
    }

    /**
     * A game on Gribouille starting now (unless said otherwise), organized by its group's creator, whose group has these words.
     *
     * @param  list<string>  $words
     * @param  array<string, mixed>  $attributes
     */
    private function gameWithWords(array $words, array $attributes = [], int $startsIn = 0): Game
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach ($words as $word) {
            Word::factory()->for($wordGroup)->create(['name' => $word]);
        }

        return Game::factory()->onGribouille()->organizedBy($organizer)->on($wordGroup)
            ->startingAt(now()->addMinutes($startsIn))
            ->create($attributes);
    }

    private function registeredPlayer(Game $game): User
    {
        $player = User::factory()->create();
        $game->players()->attach($player);

        return $player;
    }

    /**
     * The room of the game, its organizer and these players connected (in this order), its play launched: the organizer
     * chooses the word of the first turn.
     *
     * @param  array<string, mixed>  $settings  of the room
     * @return array{0: GamePlay, 1: User, 2?: User}
     */
    private function launchedPlay(Game $game, int $players = 1, array $settings = []): array
    {
        $play = GamePlay::open($game);
        $play->update($settings);
        $play->markPresent($game->organizer);
        $users = collect(range(1, $players))->map(fn (): User => $this->registeredPlayer($game))->all();
        foreach ($users as $user) {
            $play->markPresent($user);
        }
        $play->launchByOrganizer();

        return [$play, ...$users];
    }

    private function keepConnected(GamePlay $play, User ...$users): void
    {
        foreach ($users as $user) {
            $play->markPresent($user);
        }
    }

    /**
     * Lets the current turn run out, then the pause, the players staying connected.
     */
    private function endTurnAndWait(GamePlay $play, User ...$players): void
    {
        /** @var GameGuessingTurn $turn */
        $turn = $play->currentTurn();
        foreach ([$play->choosing_seconds, $play->turn_seconds] as $seconds) {
            $this->travel($seconds)->seconds();
            $this->keepConnected($play, ...$players);
        }
        $this->travel(GamePlay::PAUSE_SECONDS)->seconds();
        $this->keepConnected($play, ...$players);
        $this->assertNotSame($turn->id, $play->currentTurn()->id);
    }
}
