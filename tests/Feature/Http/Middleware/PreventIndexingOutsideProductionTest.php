<?php

namespace Tests\Feature\Http\Middleware;

use App\Http\Middleware\PreventIndexingOutsideProduction;
use Tests\TestCase;

class PreventIndexingOutsideProductionTest extends TestCase
{
    public function test_staging_pages_ask_search_engines_not_to_index_them(): void
    {
        $this->app['env'] = 'staging';

        $this->get('/explore')
            ->assertOk()
            ->assertHeader(PreventIndexingOutsideProduction::HEADER, 'noindex, nofollow');
    }

    public function test_production_pages_can_be_indexed(): void
    {
        $this->app['env'] = 'production';

        $this->get('/explore')
            ->assertOk()
            ->assertHeaderMissing(PreventIndexingOutsideProduction::HEADER);
    }
}
