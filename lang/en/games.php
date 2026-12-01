<?php

declare(strict_types=1);

return [
    'not_allowed_on_private_item' => 'A game cannot be planned on an item that only its creator can see. Make it public or open it to contributions first.',
    'already_registered' => 'You are already registered for this game.',
    'not_registered' => 'You are not registered for this game.',
    'registrations_closed' => 'Registrations for this game are closed.',
    'full' => 'This game is full.',
    'not_active' => 'This game is over or cancelled.',
    'organizer_stays' => 'The organizer of a game cannot leave it. Cancel it instead.',
    'organizer_only' => 'Only the organizer of the game can do this.',
    'link_not_yet' => 'The link can be published from :minutes minutes before the start of the game until its end.',
    'validation' => [
        'in_the_past' => 'The game must start in the future.',
        'too_far' => 'A game can be planned at most :months months ahead.',
        'too_many' => 'You already organize :max games to come. Wait for one of them to end, or cancel one.',
        'skribbl_url' => 'Paste the link of your Skribbl.io room, such as https://skribbl.io/?AbCd1234.',
    ],
    'calendar' => [
        'title' => 'Skribbl.io game: :name',
        'description' => 'The link to the game will be available on its page shortly before it starts: :url',
    ],
];
