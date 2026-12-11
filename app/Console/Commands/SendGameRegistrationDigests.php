<?php

namespace App\Console\Commands;

use App\Enums\EmailNotification;
use App\Models\Game;
use App\Notifications\Games\GameRegistrationsDigest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Emails the organizers the players who registered for their games, and those who left them, since the previous email: once a day, from 8 pm in
 * the time zone of the game, or as soon as the game starts within the hour, so that the organizer knows before it
 * starts. Organizers who do not want these emails get none, but their registrations count as told, so that turning them
 * on does not send the old ones. Runs every quarter of an hour (`routes/console.php`).
 */
#[Signature('games:send-registration-digests')]
#[Description('Email the organizers of games the players who registered since the last email')]
class SendGameRegistrationDigests extends Command
{
    /**
     * The local hour from which the email of the day is sent.
     */
    public const int EVENING_HOUR = 20;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $games = Game::query()
            ->active()
            ->where(fn ($query) => $query
                ->whereHas('players', fn ($query) => $query
                    ->whereNull('game_registrations.digest_sent_at')
                    ->whereColumn('users.id', '!=', 'games.organizer_id'))
                ->orWhereHas('departures'))
            ->with('organizer')
            ->get()
            ->filter(fn (Game $game): bool => $this->isDue($game));

        foreach ($games as $game) {
            $playerNames = $game->players()
                ->whereKeyNot($game->organizer_id)
                ->wherePivotNull('digest_sent_at')
                ->orderBy('game_registrations.created_at')
                ->pluck('users.name')
                ->all();

            $departures = $game->departures()->with('user')->oldest()->get();
            $leftNames = $departures->pluck('user.name')->filter()->unique()->values()->all();

            DB::transaction(function () use ($game, $departures): void {
                $game->players()->newPivotQuery()->whereNull('digest_sent_at')->update(['digest_sent_at' => now()]);
                $game->departures()->whereKey($departures->modelKeys())->delete();
                $game->forceFill(['registrations_digest_sent_at' => now()])->save();
            });

            if (($playerNames !== [] || $leftNames !== []) && $game->organizer->wantsEmail(EmailNotification::GameOrganizing)) {
                $game->organizer->notify(new GameRegistrationsDigest($game, $playerNames, $leftNames));
            }
        }

        $this->info(__('games.command.digests_sent', ['count' => $games->count()]));

        return self::SUCCESS;
    }

    /**
     * From 8 pm in the game's time zone when no email was sent that day yet, or when the game starts within the hour.
     */
    private function isDue(Game $game): bool
    {
        if ($game->scheduled_at->lessThanOrEqualTo(now()->addHour())) {
            return true;
        }

        $localNow = now()->setTimezone($game->timezone);
        $lastSentOn = $game->registrations_digest_sent_at?->copy()->setTimezone($game->timezone)->toDateString();

        return $localNow->hour >= self::EVENING_HOUR && ($lastSentOn === null || $lastSentOn < $localNow->toDateString());
    }
}
