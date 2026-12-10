<?php

declare(strict_types=1);

return [
    'site_name' => 'Gribouille',
    'description' => 'Create your own word lists for drawing and guessing games, alone or together, then gather them into a game and export its words.',
    'explore' => [
        'title' => 'Explore',
        'description' => 'Browse the word lists shared by the community and export them for your games.',
    ],
    'privacy' => [
        'title' => 'Privacy policy',
        'description' => 'Which data Gribouille keeps about you, why, and how to delete it.',
    ],
    'word_group' => [
        'description' => 'A list of one word to export for your games: :words|A list of :count words to export for your games: :words',
    ],
    'group_collection' => [
        'description' => 'A collection of one word group for drawing and guessing games: :groups|A collection of :count word groups for drawing and guessing games: :groups',
    ],
    'game' => [
        'title' => [
            'gribouille' => 'Gribouille game: :name',
            'skribbl' => 'Skribbl.io game: :name',
            'other' => 'Drawing game: :name',
        ],
        'description' => [
            'gribouille' => 'The Gribouille game “:name”, :date. Register to play in its room.',
            'skribbl' => 'The Skribbl.io game “:name”, :date. Register to get the link when it opens.',
            'other' => 'The drawing game “:name”, :date. Register to get the link when it opens.',
        ],
    ],
];
