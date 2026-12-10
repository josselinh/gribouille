<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Pages\IndexedLocales;
use App\Models\Game;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * A game as an iCalendar event (`.ics`), to add it to Apple Calendar, Outlook or any other calendar: its dates in UTC,
 * shown by the calendar in its user's time zone, its text, and the address of its page, where the link of the room
 * appears when the game opens.
 */
class GameCalendarController extends Controller
{
    public function __invoke(Game $game): Response
    {
        Gate::authorize('view', $game);

        $url = IndexedLocales::urlIn("/games/{$game->getKey()}", $game->language);
        $description = implode("\n\n", array_filter([
            $game->description,
            __("games.calendar.description.{$game->location->value}", ['url' => $url]),
        ]));

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Gribouille//Games//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            "UID:{$game->getKey()}@".parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.$this->formatDate(now()),
            'DTSTART:'.$this->formatDate($game->scheduled_at),
            'DTEND:'.$this->formatDate($game->ends_at),
            'SUMMARY:'.$this->escape(__("games.calendar.title.{$game->location->value}", ['name' => $game->title])),
            'DESCRIPTION:'.$this->escape($description),
            'URL:'.$url,
            'STATUS:'.($game->isCancelled() ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return response(implode("\r\n", array_map($this->fold(...), $lines))."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="gribouille-game.ics"',
        ]);
    }

    private function formatDate(Carbon $date): string
    {
        return $date->copy()->utc()->format('Ymd\THis\Z');
    }

    /**
     * Escapes a text value (RFC 5545, 3.3.11).
     */
    private function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    /**
     * Folds a line longer than 75 octets (RFC 5545, 3.1), without cutting a multibyte character.
     */
    private function fold(string $line): string
    {
        $folded = '';
        $current = '';
        foreach (mb_str_split($line) as $character) {
            if (strlen($current.$character) > 75) {
                $folded .= $current."\r\n ";
                $current = '';
            }
            $current .= $character;
        }

        return $folded.$current;
    }
}
