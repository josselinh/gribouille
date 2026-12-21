<?php

namespace App\Enums;

/**
 * How an Impostor round ended (see `GameImpostorRound`).
 */
enum GameImpostorOutcome: string
{
    /** The impostor was caught and failed to guess the word. */
    case ArtistsWon = 'artists_won';

    /** The impostor escaped the vote (or there was a tie). */
    case ImpostorEscaped = 'impostor_escaped';

    /** The impostor was caught but stole victory by guessing the word. */
    case ImpostorGuessed = 'impostor_guessed';

    /** The impostor disconnected or was excluded before the round finished. */
    case ImpostorLeft = 'impostor_left';
}
