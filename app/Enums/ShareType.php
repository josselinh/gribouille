<?php

namespace App\Enums;

/**
 * What the creator of a shared group or collection lets one of its members do. Contributing also requires the item to
 * be open to contributions. Name, visibility, options, sharing and deletion always stay with the creator.
 */
enum ShareType: string
{
    /** The member only sees the item (a private one) and exports its words, without contributing. */
    case View = 'view';

    /** The member adds content and changes or removes their own contributions only. */
    case Partial = 'partial';

    /** The member also changes or removes the contributions of everyone else, the creator's included. */
    case Full = 'full';

    /**
     * Whether the member may contribute, while the item is open to contributions.
     */
    public function allowsContributing(): bool
    {
        return $this !== self::View;
    }
}
