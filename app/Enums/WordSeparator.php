<?php

namespace App\Enums;

/**
 * How the exported words of a game are separated: by commas (as Skribbl.io expects them), or one per line.
 */
enum WordSeparator: string
{
    case Comma = 'comma';

    case Line = 'line';
}
