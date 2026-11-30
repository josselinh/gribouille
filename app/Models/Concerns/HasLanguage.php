<?php

namespace App\Models\Concerns;

use App\Enums\Locale;

/**
 * Language of the content of a group (its words) or of a collection (its groups, which must all be in the
 * collection's language). It is independent of the interface language: a user may browse in English the
 * lists written in French.
 *
 * @property Locale $language
 */
trait HasLanguage
{
    public function initializeHasLanguage(): void
    {
        $this->mergeCasts(['language' => Locale::class]);
        $this->attributes['language'] ??= Locale::En->value;
    }
}
