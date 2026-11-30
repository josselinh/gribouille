<?php

namespace App\Models\Builders;

use App\Models\WordGroup;

/**
 * @extends ItemBuilder<WordGroup>
 */
class WordGroupBuilder extends ItemBuilder
{
    /**
     * The groups that search engines may index: public ones with words.
     */
    public function indexable(): static
    {
        return $this->visibleTo(null)->whereHas('words');
    }
}
