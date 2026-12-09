<?php

namespace App\Enums;

/**
 * Where a game is played, chosen when it is planned and never changed: here, on Gribouille (not available yet), in a
 * Skribbl.io room, or on another site. A game played elsewhere gets the link of its room (`room_url`), checked by
 * `roomUrlRules()`, and exports its words with the settings of its place.
 */
enum GameLocation: string
{
    case Gribouille = 'gribouille';

    case Skribbl = 'skribbl';

    case Other = 'other';

    /**
     * Addresses of Skribbl.io rooms, with or without `www`.
     */
    private const string SKRIBBL_URL_PATTERN = '~^https://(www\.)?skribbl\.io/\?[A-Za-z0-9_-]+$~';

    /**
     * Whether a game can be planned there: the game of Gribouille itself is not built yet.
     */
    public function isAvailable(): bool
    {
        return $this !== self::Gribouille;
    }

    /**
     * The places a game can be planned in.
     *
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), fn (self $location): bool => $location->isAvailable()));
    }

    /**
     * The rules of the link of a room there: a Skribbl.io room, or any https address.
     *
     * @return list<string>
     */
    public function roomUrlRules(): array
    {
        return match ($this) {
            self::Skribbl => ['string', 'max:255', 'regex:'.self::SKRIBBL_URL_PATTERN],
            default => ['string', 'max:255', 'url:https'],
        };
    }

    /**
     * The message refusing a link that does not match `roomUrlRules()`.
     */
    public function invalidRoomUrlMessage(): string
    {
        return match ($this) {
            self::Skribbl => __('games.validation.skribbl_url'),
            default => __('games.validation.room_url'),
        };
    }
}
