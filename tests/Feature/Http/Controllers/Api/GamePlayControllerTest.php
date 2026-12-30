<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\GamePlayEndReason;
use App\Enums\Visibility;
use App\Events\GameChatMessageSent;
use App\Events\GameSpectatorCommentSent;
use App\Models\Game;
use App\Models\GameDrawingReport;
use App\Models\GamePlay;
use App\Models\User;
use App\Models\Word;
use App\Models\WordGroup;
use App\Notifications\Games\GameRoomOpened;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GamePlayControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_organizer_opens_the_room(): void
    {
        $game = $this->gameWithWords(['apple']);
        $player = $this->registeredPlayer($game);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play")->assertForbidden();
        $this->assertFalse($game->play()->exists());

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play")
            ->assertCreated()
            ->assertJsonPath('data.opened_at', fn (?string $openedAt): bool => $openedAt !== null);
        $this->assertTrue($game->play()->exists());
        $this->assertNotNull($game->play()->firstOrFail()->opened_at);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play")->assertForbidden();
    }

    public function test_the_room_takes_the_settings_of_the_game_and_its_players_are_told_once_it_opens(): void
    {
        Notification::fake();
        $game = $this->gameWithWords(['apple']);
        $game->update(['turn_seconds' => 45, 'word_choices' => 5, 'revealed_letters' => 0, 'shows_word_group' => true]);
        $player = $this->registeredPlayer($game);
        $withoutReminder = $this->registeredPlayer($game);
        $game->players()->updateExistingPivot($withoutReminder->id, ['reminder' => null]);

        GamePlay::open($game);
        GamePlay::open($game);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")
            ->assertOk()
            ->assertJsonPath('data.settings.turn_seconds', 45)
            ->assertJsonPath('data.settings.word_choices', 5)
            ->assertJsonPath('data.settings.revealed_letters', 0)
            ->assertJsonPath('data.settings.shows_word_group', true);
        Notification::assertSentToTimes($player, GameRoomOpened::class, 1);
        Notification::assertSentToTimes($game->organizer, GameRoomOpened::class, 1);
        Notification::assertSentToTimes($withoutReminder, GameRoomOpened::class, 1);
    }

    public function test_only_its_players_enter_the_room(): void
    {
        $game = $this->gameWithWords(['apple']);
        GamePlay::open($game);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/presence")
            ->assertOk()
            ->assertJsonPath('data.participants.0.id', $game->organizer->id)
            ->assertJsonPath('data.participants.0.is_connected', true)
            ->assertJsonPath('data.participants.0.is_organizer', true);
        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/play/presence")->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}/play")->assertForbidden();
    }

    public function test_the_room_must_be_open_to_enter_it(): void
    {
        $game = $this->gameWithWords(['apple']);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/presence")->assertNotFound();
    }

    public function test_the_organizer_launches_the_play_once_two_players_are_there(): void
    {
        $game = $this->gameWithWords(['apple']);
        $player = $this->registeredPlayer($game);
        GamePlay::open($game)->markPresent($game->organizer);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['play' => __('games.play.cannot_launch')]);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence");
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/start")->assertForbidden();
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'playing')
            ->assertJsonPath('data.turn.drawer_id', $game->organizer->id);
    }

    public function test_a_room_without_words_cannot_launch(): void
    {
        $game = $this->gameWithWords([]);
        $play = GamePlay::open($game);
        $play->markPresent($game->organizer);
        $play->markPresent($this->registeredPlayer($game));

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertJsonValidationErrors(['play' => __('games.play.no_words')]);
    }

    public function test_only_the_drawer_gets_the_words_offered_and_the_word_chosen(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $wordId = $play->words()->value('id');

        $this->actingAs($player)->getJson("/api/games/{$game->id}/play")->assertJsonPath('data.choices', []);
        $this->actingAs($game->organizer)->getJson("/api/games/{$game->id}/play")
            ->assertJsonPath('data.choices', [['id' => $wordId, 'name' => 'apple', 'word_group_name' => null]]);
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/choice", ['word_id' => $wordId])
            ->assertJsonValidationErrors(['word_id' => __('games.play.not_choosing')]);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/choice", ['word_id' => $wordId])
            ->assertOk()
            ->assertJsonPath('data.turn.word', 'apple');
        $this->actingAs($player)->getJson("/api/games/{$game->id}/play")
            ->assertJsonPath('data.turn.word', null)
            ->assertJsonPath('data.turn.hint', [null, null, null, null, null]);
    }

    public function test_the_room_names_the_group_of_the_word_when_it_shows_it_even_to_players_who_cannot_see_it(): void
    {
        $organizer = User::factory()->create();
        $secret = WordGroup::factory()->private()->createdBy($organizer)->create(['name' => 'Fruits']);
        Word::factory()->for($secret)->create(['name' => 'apple']);
        $game = Game::factory()->onGribouille()->organizedBy($organizer)->on($secret)->startingAt()->create();
        [$play, $player] = $this->launchedPlay($game);
        $play->update(['shows_word_group' => true]);
        $play->choose($organizer, $play->words()->value('id'));

        $this->actingAs($player)->getJson("/api/games/{$game->id}/play")->assertJsonPath('data.turn.word_group_name', 'Fruits');
    }

    public function test_a_player_guesses_the_word(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/messages", ['text' => ' Apple '])
            ->assertOk()
            ->assertJsonPath('outcome', 'correct')
            ->assertJsonPath('word', 'apple')
            ->assertJsonPath('play.turn.number', 2)
            ->assertJsonPath('play.previous_turn.word', 'apple')
            ->assertJsonPath('play.previous_turn.guesses.0.user_id', $player->id);
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/messages", ['text' => str_repeat('a', GamePlay::MESSAGE_MAX_LENGTH + 1)])
            ->assertJsonValidationErrors('text');
    }

    public function test_the_organizer_ends_the_play_and_whoever_sees_the_game_sees_its_ranking_and_gallery(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/end")->assertForbidden();
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/end")
            ->assertOk()
            ->assertJsonPath('data.status', 'ended')
            ->assertJsonPath('data.end_reason', 'organizer');
        $this->actingAs($player)->getJson("/api/games/{$game->id}")->assertJsonPath('data.status', 'past');

        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.status', 'ended')
            ->assertJsonCount(2, 'data.play.results.participants')
            ->assertJsonPath('data.play.results.gallery.0.word', 'apple')
            ->assertJsonPath('data.play.results.gallery.0.has_drawing', false);
        $this->actingAs(User::factory()->create())->getJson("/api/games/{$game->id}/play")
            ->assertOk()
            ->assertJsonPath('data.status', 'ended');
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/messages", ['text' => 'hello'])->assertConflict();
    }

    public function test_the_drawer_sends_the_drawing_of_their_ended_turn_once_for_the_gallery(): void
    {
        Storage::fake('local');
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));
        $turn = $play->currentTurn();
        $drawing = fn (): UploadedFile => UploadedFile::fake()->create('drawing.webp', 20, 'image/webp');

        $this->actingAs($game->organizer)->put("/api/games/{$game->id}/play/turns/{$turn->id}/drawing", ['drawing' => $drawing()], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors(['drawing' => __('games.play.drawing_refused')]);
        $play->say($player, 'apple');

        $this->actingAs($player)->put("/api/games/{$game->id}/play/turns/{$turn->id}/drawing", ['drawing' => $drawing()], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->actingAs($game->organizer)->put("/api/games/{$game->id}/play/turns/{$turn->id}/drawing", ['drawing' => $drawing()], ['Accept' => 'application/json'])
            ->assertNoContent();
        $this->actingAs($game->organizer)->put("/api/games/{$game->id}/play/turns/{$turn->id}/drawing", ['drawing' => $drawing()], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        Storage::disk('local')->assertExists("game-drawings/{$game->id}/{$turn->id}.webp");
        $this->actingAs($player)->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->actingAs(User::factory()->create())->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")->assertForbidden();
    }

    public function test_guests_see_the_results_of_a_public_play_over_without_the_users(): void
    {
        Storage::fake('local');
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));
        $turn = $play->currentTurn();
        $play->say($player, 'apple');
        $turn->update(['drawing_path' => UploadedFile::fake()->image('drawing.png')->store('game-drawings', 'local')]);
        $play->finish(GamePlayEndReason::Organizer);

        $response = $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results.participants.0.id', '1')
            ->assertJsonPath('data.play.results.participants.0.name', 'Player 1')
            ->assertJsonPath('data.play.results.participants.1.name', 'Player 2')
            ->assertJsonPath('data.play.results.gallery.0.word', 'apple')
            ->assertJsonPath('data.play.results.gallery.0.drawer', ['id' => '1', 'name' => 'Player 1']);
        foreach ([$game->organizer, $player] as $user) {
            $this->assertStringNotContainsString($user->id, $response->getContent());
            $this->assertStringNotContainsString(json_encode($user->name), $response->getContent());
        }
        $this->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_guests_cannot_see_a_play_still_on(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play] = $this->launchedPlay($game);
        $turn = $play->currentTurn();

        $this->getJson("/api/games/{$game->id}")
            ->assertOk()
            ->assertJsonPath('data.play.results', null);
        $this->getJson("/api/games/{$game->id}/play")->assertUnauthorized();
        $this->getJson("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")->assertForbidden();
    }

    public function test_guests_cannot_find_the_results_of_a_private_game(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play] = $this->launchedPlay($game);
        $turn = $play->currentTurn();
        $play->finish(GamePlayEndReason::Organizer);
        $game->update(['visibility' => Visibility::Private]);

        $this->getJson("/api/games/{$game->id}")->assertNotFound();
        $this->getJson("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")->assertNotFound();
    }

    public function test_a_play_ended_without_launching_has_no_results(): void
    {
        $emptyGame = $this->gameWithWords(['apple']);
        GamePlay::open($emptyGame)->finish(GamePlayEndReason::Organizer);

        $this->actingAs($emptyGame->organizer)->getJson("/api/games/{$emptyGame->id}")
            ->assertOk()
            ->assertJsonPath('data.play.status', 'ended')
            ->assertJsonPath('data.play.results', null);
        $this->getJson("/api/games/{$emptyGame->id}")
            ->assertOk()
            ->assertJsonPath('data.play.status', 'ended')
            ->assertJsonPath('data.play.results', null);

        $lobbyGame = $this->gameWithWords(['apple']);
        $lobbyPlay = GamePlay::open($lobbyGame);
        $lobbyPlay->markPresent($this->registeredPlayer($lobbyGame));
        $lobbyPlay->finish(GamePlayEndReason::Organizer);

        $this->actingAs($lobbyGame->organizer)->getJson("/api/games/{$lobbyGame->id}")
            ->assertOk()
            ->assertJsonPath('data.play.status', 'ended')
            ->assertJsonPath('data.play.results', null);
    }

    public function test_a_browser_that_cannot_encode_webp_sends_a_png(): void
    {
        Storage::fake('local');
        $game = $this->gameWithWords(['apple']);
        [$play, $player] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));
        $turn = $play->currentTurn();
        $play->say($player, 'apple');

        $this->actingAs($game->organizer)->put(
            "/api/games/{$game->id}/play/turns/{$turn->id}/drawing",
            ['drawing' => UploadedFile::fake()->image('drawing.png')],
            ['Accept' => 'application/json'],
        )->assertNoContent();

        $this->get("/api/games/{$game->id}/play/turns/{$turn->id}/drawing")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_a_turn_of_another_game_answers_404(): void
    {
        $game = $this->gameWithWords(['apple']);
        $otherGame = $this->gameWithWords(['pear']);
        [$play] = $this->launchedPlay($otherGame);

        $this->actingAs($game->organizer)->get("/api/games/{$game->id}/play/turns/{$play->currentTurn()->id}/drawing")->assertNotFound();
    }

    public function test_the_organizer_excludes_a_player_whose_turn_ends_and_who_keeps_their_points_but_never_enters_again(): void
    {
        $game = $this->gameWithWords(['apple', 'pear']);
        [$play, $player] = $this->launchedPlay($game);
        $third = $this->registeredPlayer($game);
        $play->markPresent($third);
        $play->choose($game->organizer, $play->currentTurn()->choices[0]);
        $play->say($player, (string) $play->currentTurn()->word);
        $play->say($third, (string) $play->currentTurn()->word);
        $this->travel(GamePlay::PAUSE_SECONDS + 1)->seconds();
        $play->progress();
        $this->assertSame($player->id, $play->currentTurn()->drawer_id);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/participants/{$game->organizer_id}/exclusion")
            ->assertJsonValidationErrors(['user' => __('games.play.cannot_exclude')]);
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/participants/{$player->id}/exclusion")->assertUnprocessable();
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/participants/{$player->id}/exclusion")
            ->assertOk()
            ->assertJsonPath('data.participants.1.id', $player->id)
            ->assertJsonPath('data.participants.1.is_excluded', true)
            ->assertJsonPath('data.participants.1.is_connected', false)
            ->assertJsonPath('data.turn.end_reason', 'drawer_left');

        $this->assertGreaterThan(0, $play->participationOf($player)->score);
        $this->actingAs($player)->getJson("/api/games/{$game->id}/play")->assertStatus(410)->assertJsonPath('message', __('games.play.excluded'));
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertStatus(410);
        $this->assertTrue($game->isPlayedBy($player));
    }

    public function test_players_exclude_one_of_them_once_more_than_half_of_the_other_connected_players_vote_so(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play, $voter] = $this->launchedPlay($game);
        [$secondVoter, $target] = [$this->registeredPlayer($game), $this->registeredPlayer($game)];
        $play->markPresent($secondVoter);
        $play->markPresent($target);
        $exclusion = "/api/games/{$game->id}/play/participants/{$target->id}/exclusion";

        $this->actingAs($voter)->postJson($exclusion)
            ->assertOk()
            ->assertJsonPath('data.participants.3.is_excluded', false)
            ->assertJsonPath('data.participants.3.exclusion_votes', 1)
            ->assertJsonPath('data.participants.3.exclusion_votes_needed', 2)
            ->assertJsonPath('data.my_exclusion_votes', [$target->id]);
        $this->actingAs($voter)->deleteJson($exclusion)
            ->assertJsonPath('data.participants.3.exclusion_votes', 0)
            ->assertJsonPath('data.my_exclusion_votes', []);
        $this->actingAs($voter)->postJson($exclusion);
        $play->participants()->updateExistingPivot($voter->id, ['last_seen_at' => now()->subSeconds(GamePlay::CONNECTED_SECONDS + 1)]);
        $this->actingAs($secondVoter)->postJson($exclusion)
            ->assertJsonPath('data.participants.3.is_excluded', false)
            ->assertJsonPath('data.participants.3.exclusion_votes', 1);

        $play->markPresent($voter);
        $this->actingAs($secondVoter)->postJson($exclusion)
            ->assertJsonPath('data.participants.3.is_excluded', true)
            ->assertJsonPath('data.my_exclusion_votes', []);
    }

    public function test_players_report_a_drawing_whose_turn_is_cancelled_once_half_of_those_guessing_did(): void
    {
        Storage::fake('local');
        $game = $this->gameWithWords(['apple']);
        [$play, $finder] = $this->launchedPlay($game);
        [$second, $third] = [$this->registeredPlayer($game), $this->registeredPlayer($game)];
        $play->markPresent($second);
        $play->markPresent($third);
        $play->choose($game->organizer, $play->words()->value('id'));
        $play->say($finder, 'apple');
        $turn = $play->currentTurn();
        $report = fn (User $user) => $this->actingAs($user)->post(
            "/api/games/{$game->id}/play/turns/{$turn->id}/report",
            ['drawing' => UploadedFile::fake()->create('drawing.webp', 20, 'image/webp')],
            ['Accept' => 'application/json'],
        );

        $report($finder)->assertOk()->assertJsonPath('data.turn.status', 'drawing')->assertJsonPath('data.turn.reported_by_me', true);
        $report($finder)->assertJsonValidationErrors(['drawing' => __('games.play.cannot_report')]);
        $report($game->organizer)->assertUnprocessable();
        $report($second)->assertOk()
            ->assertJsonPath('data.turn.end_reason', 'reported')
            ->assertJsonPath('data.turn.guesses', [])
            ->assertJsonPath('data.turn.drawer_points', 0);

        $this->assertSame(0, $play->participationOf($finder)->score);
        $reports = GameDrawingReport::query()->where('game_guessing_turn_id', $turn->id)->get();
        $this->assertCount(2, $reports);
        $this->assertSame('apple', $reports->first()->word);
        Storage::disk('local')->assertExists($reports->pluck('drawing_path')->all());
        $this->actingAs($game->organizer)->put("/api/games/{$game->id}/play/turns/{$turn->id}/drawing", ['drawing' => UploadedFile::fake()->create('drawing.webp', 20, 'image/webp')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $play->finish(GamePlayEndReason::Organizer);
        $this->actingAs($third)->getJson("/api/games/{$game->id}")->assertJsonPath('data.play.results.gallery', []);
    }

    public function test_reporting_in_two_player_game_records_report_without_cancelling_turn(): void
    {
        Storage::fake('local');
        $game = $this->gameWithWords(['apple']);
        [$play, $guesser] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));
        $turn = $play->currentTurn();

        $this->actingAs($guesser)->post(
            "/api/games/{$game->id}/play/turns/{$turn->id}/report",
            ['drawing' => UploadedFile::fake()->create('drawing.webp', 20, 'image/webp')],
            ['Accept' => 'application/json'],
        )
            ->assertOk()
            ->assertJsonPath('data.turn.status', 'drawing')
            ->assertJsonPath('data.turn.end_reason', null)
            ->assertJsonPath('data.turn.reported_by_me', true);

        $this->assertDatabaseCount('game_drawing_reports', 1);
    }

    public function test_whoever_sees_the_game_watches_its_room_without_being_one_of_its_players(): void
    {
        $game = $this->gameWithWords(['apple']);
        $player = $this->registeredPlayer($game);
        $spectator = User::factory()->create();
        GamePlay::open($game)->markPresent($player);

        $this->postJson("/api/games/{$game->id}/play/spectating")->assertUnauthorized();
        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/spectating")
            ->assertOk()
            ->assertJsonCount(1, 'data.participants')
            ->assertJsonPath('data.spectators', [['id' => $spectator->id, 'name' => $spectator->name]]);
        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/spectating")->assertOk();

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")
            ->assertJsonCount(1, 'data.participants')
            ->assertJsonPath('data.spectators', [['id' => $spectator->id, 'name' => $spectator->name]]);
        $this->assertSame(1, $game->fresh()->players()->whereKeyNot($game->organizer_id)->count());
    }

    public function test_the_room_must_be_open_to_watch_it(): void
    {
        $game = $this->gameWithWords(['apple']);
        $hiddenGame = Game::factory()->onGribouille()->ongoing()->private()->create();
        GamePlay::factory()->for($hiddenGame)->create();

        $this->actingAs(User::factory()->create())->postJson("/api/games/{$game->id}/play/spectating")->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson("/api/games/{$hiddenGame->id}/play/spectating")->assertNotFound();
    }

    public function test_a_spectator_never_gets_the_word_of_the_turn_even_its_drawer_on_another_screen(): void
    {
        $game = $this->gameWithWords(['apple']);
        [$play] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/spectating")
            ->assertOk()
            ->assertJsonPath('data.turn.word', null)
            ->assertJsonPath('data.turn.hint', [null, null, null, null, null])
            ->assertJsonPath('data.choices', []);
    }

    public function test_spectators_comment_to_everyone_in_the_waiting_room_then_to_each_other_during_the_play(): void
    {
        Event::fake([GameChatMessageSent::class, GameSpectatorCommentSent::class]);
        $game = $this->gameWithWords(['apple']);
        $spectator = User::factory()->create();
        $play = GamePlay::open($game);

        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/comments", ['text' => 'Good luck!'])
            ->assertOk()
            ->assertJsonPath('outcome', 'sent');
        Event::assertDispatched(GameChatMessageSent::class, fn (GameChatMessageSent $event): bool => $event->message['is_spectator'] && $event->message['user_name'] === $spectator->name);

        $player = $this->registeredPlayer($game);
        $play->markPresent($game->organizer);
        $play->markPresent($player);
        $play->launchByOrganizer();
        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/comments", ['text' => 'Nice drawing'])
            ->assertOk()
            ->assertJsonPath('play.messages.1.text', 'Nice drawing');

        Event::assertDispatchedTimes(GameChatMessageSent::class, 1);
        Event::assertDispatched(GameSpectatorCommentSent::class, fn (GameSpectatorCommentSent $event): bool => $event->message['text'] === 'Nice drawing');
        $this->actingAs($player)->getJson("/api/games/{$game->id}/play")
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.messages.0.text', 'Good luck!');
        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/comments", ['text' => str_repeat('a', GamePlay::MESSAGE_MAX_LENGTH + 1)])
            ->assertJsonValidationErrors('text');
    }

    public function test_during_a_pause_a_comment_that_would_be_a_guess_is_only_shown_to_its_author(): void
    {
        Event::fake([GameChatMessageSent::class]);
        $game = $this->gameWithWords(['apple']);
        [$play] = $this->launchedPlay($game);
        $play->choose($game->organizer, $play->words()->value('id'));
        $play->pause();
        $spectator = User::factory()->create();

        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/comments", ['text' => 'Aple'])
            ->assertJsonPath('outcome', 'hidden');
        Event::assertNotDispatched(GameChatMessageSent::class);

        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/comments", ['text' => 'Take your time'])
            ->assertJsonPath('outcome', 'sent');
        Event::assertDispatched(GameChatMessageSent::class, fn (GameChatMessageSent $event): bool => $event->message['text'] === 'Take your time');
    }

    public function test_the_organizer_excludes_a_spectator_who_never_watches_again_but_still_plays(): void
    {
        $game = $this->gameWithWords(['apple']);
        $player = $this->registeredPlayer($game);
        $spectator = $this->registeredPlayer($game);
        GamePlay::open($game)->markWatching($spectator);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/spectators/{$spectator->id}/exclusion")->assertForbidden();
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/spectators/{$player->id}/exclusion")
            ->assertJsonValidationErrors(['user' => __('games.play.cannot_exclude_spectator')]);
        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/spectators/{$spectator->id}/exclusion")
            ->assertOk()
            ->assertJsonPath('data.spectators', []);

        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/spectating")
            ->assertStatus(410)
            ->assertJsonPath('message', __('games.play.excluded_spectator'));
        $this->actingAs($spectator)->postJson("/api/games/{$game->id}/play/presence")->assertOk();
    }

    public function test_lobby_state_lists_registered_players_and_omits_them_once_playing(): void
    {
        $game = $this->gameWithWords(['apple']);
        $player = $this->registeredPlayer($game);
        GamePlay::open($game);

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/presence")
            ->assertOk()
            ->assertJsonCount(1, 'data.participants')
            ->assertJsonPath('data.registered_players', [
                ['id' => $game->organizer->id, 'name' => $game->organizer->name],
                ['id' => $player->id, 'name' => $player->name],
            ]);

        $this->actingAs($player)->postJson("/api/games/{$game->id}/play/presence")->assertOk();

        $this->actingAs($game->organizer)->postJson("/api/games/{$game->id}/play/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'playing')
            ->assertJsonMissingPath('data.registered_players');
    }

    /**
     * A game on Gribouille starting now (unless said otherwise), organized by its group's creator, whose group has these
     * words.
     *
     * @param  list<string>  $words
     */
    private function gameWithWords(array $words, int $startsIn = 0): Game
    {
        $organizer = User::factory()->create();
        $wordGroup = WordGroup::factory()->public()->createdBy($organizer)->create();
        foreach ($words as $word) {
            Word::factory()->for($wordGroup)->create(['name' => $word]);
        }

        return Game::factory()->onGribouille()->organizedBy($organizer)->on($wordGroup)
            ->startingAt(now()->addMinutes($startsIn))
            ->create();
    }

    private function registeredPlayer(Game $game): User
    {
        $player = User::factory()->create();
        $game->players()->attach($player);

        return $player;
    }

    /**
     * The room of the game, its organizer and a player connected, its play launched: the organizer chooses the word.
     *
     * @return array{0: GamePlay, 1: User}
     */
    private function launchedPlay(Game $game): array
    {
        $play = GamePlay::open($game);
        $player = $this->registeredPlayer($game);
        $play->markPresent($game->organizer);
        $play->markPresent($player);
        $play->launchByOrganizer();

        return [$play, $player];
    }
}
