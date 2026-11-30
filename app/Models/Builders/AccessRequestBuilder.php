<?php

namespace App\Models\Builders;

use App\Enums\AccessRequestStatus;
use App\Models\GroupCollectionAccessRequest;
use App\Models\WordGroupAccessRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * @template TModel of WordGroupAccessRequest|GroupCollectionAccessRequest
 *
 * @extends Builder<TModel>
 */
class AccessRequestBuilder extends Builder
{
    public function pending(): static
    {
        return $this->where($this->qualifyColumn('status'), AccessRequestStatus::Pending);
    }
}
