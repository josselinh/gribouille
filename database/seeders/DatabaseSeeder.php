<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the communities of each content language with real lists (no Faker), then the demo account
     * (test@example.com) and the activity linking them. Every seeded user's password is "password".
     */
    public function run(): void
    {
        $this->call([
            EnglishCommunitySeeder::class,
            FrenchCommunitySeeder::class,
            GermanCommunitySeeder::class,
            CommunityActivitySeeder::class,
        ]);
    }
}
