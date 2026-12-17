<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SpaRoutingTest extends TestCase
{
    #[TestWith(['/'])]
    #[TestWith(['/user/profile'])]
    #[TestWith(['/login'])]
    #[TestWith(['/connect'])]
    #[TestWith(['/link'])]
    #[TestWith(['/reset-password/some-token'])]
    #[TestWith(['/email/verify'])]
    #[TestWith(['/admin'])]
    #[TestWith(['/admin/users'])]
    #[TestWith(['/admin/users/some-id'])]
    #[TestWith(['/admin/reports'])]
    #[TestWith(['/admin/exclusions'])]
    #[TestWith(['/admin/online'])]
    public function test_renders_spa_shell_for_front_end_paths(string $path): void
    {
        $this->get($path)->assertOk()->assertViewIs('app');
    }

    public function test_spa_shell_links_the_manifest_with_a_hash_of_its_content(): void
    {
        $hash = substr(hash_file('xxh128', public_path('manifest.webmanifest')), 0, 12);

        $this->get('/')->assertOk()->assertSee('<link rel="manifest" href="/manifest.webmanifest?v='.$hash.'">', false);
    }

    public function test_unknown_front_end_path_renders_spa_shell_with_404(): void
    {
        $this->get('/any/unknown/page')->assertNotFound()->assertViewIs('app');
    }

    public function test_unknown_api_path_returns_404_json(): void
    {
        $this->getJson('/api/does-not-exist')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }
}
