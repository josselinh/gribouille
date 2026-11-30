<?php

namespace Database\Seeders;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\Visibility;

/**
 * A few German lists, so that the German filter of the Explorer finds something. German is a content language
 * only: its users have an English interface.
 */
class GermanCommunitySeeder extends CommunitySeeder
{
    protected function language(): Locale
    {
        return Locale::De;
    }

    protected function users(): array
    {
        return [
            'lukas' => ['name' => 'Lukas Schmidt', 'locale' => InterfaceLocale::En],
            'mia' => ['name' => 'Mia Weber', 'locale' => InterfaceLocale::En],
        ];
    }

    protected function wordGroups(): array
    {
        return [
            'Tiere' => [
                'author' => 'lukas', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 6, 'favorites' => 1,
                'words' => ['Hund', 'Katze', 'Pferd', 'Kuh', 'Schwein', 'Schaf', 'Ziege', 'Huhn', 'Ente', 'Hase', 'Fuchs', 'Bär', 'Wolf', 'Löwe', 'Elefant', 'Giraffe', 'Affe', 'Pinguin'],
                'contributions' => ['mia' => ['Igel', 'Eichhörnchen']],
            ],
            'Essen und Trinken' => [
                'author' => 'mia', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 13, 'favorites' => 1,
                'words' => ['Brezel', 'Bratwurst', 'Sauerkraut', 'Schnitzel', 'Apfelstrudel', 'Kartoffelsalat', 'Brot', 'Käse', 'Kuchen', 'Spätzle', 'Kaffee', 'Apfelschorle', 'Lebkuchen', 'Knödel', 'Senf'],
            ],
        ];
    }

    protected function groupCollections(): array
    {
        return [
            'Spieleabend' => [
                'author' => 'lukas', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 4, 'favorites' => 1,
                'groups' => ['Tiere', 'Essen und Trinken'],
            ],
        ];
    }
}
