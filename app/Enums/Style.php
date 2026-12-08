<?php

namespace App\Enums;

/**
 * Visual style of the interface chosen by a user: Christmas by default (cranberry and pine, falling snow), spring
 * (leaf green and blossom, drifting petals), summer (sea blue and sand, rising sun glints), autumn (rust and amber,
 * falling leaves), colourful (rounded font, vivid colours, outlined cards) or sober. It combines with the colour theme.
 */
enum Style: string
{
    case Sober = 'sober';

    case Colorful = 'colorful';

    case Christmas = 'christmas';

    case Spring = 'spring';

    case Summer = 'summer';

    case Autumn = 'autumn';
}
