<?php

declare(strict_types=1);

return [
    'site_name' => 'Gribouille',
    'description' => 'Build custom word lists alone or with friends, then play drawing and guessing games live on Gribouille or export your words for other sites.',
    'explore' => [
        'title' => 'Explore',
        'description' => 'Browse the word lists shared by the community to play on Gribouille or export for your games.',
    ],
    'draw' => [
        'title' => 'Free draw',
        'description' => 'Practice your drawing skills or test the tools freely on Gribouille.',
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
