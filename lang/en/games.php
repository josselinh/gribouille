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
    'mail' => [
        'greeting' => 'Hello :name,',
        'open' => 'See the game',
        'outro' => 'You can choose which emails you receive in your preferences.',
        'link_published' => [
            'subject' => 'The game on “:name” is opening',
            'line' => 'The organizer of the game of :date on “:name” published the link to join it.',
            'action' => 'Join the game',
        ],
        'cancelled' => [
            'subject' => 'Game cancelled on “:name”',
            'line' => 'The game of :date on “:name” was cancelled by its organizer.',
        ],
        'rescheduled' => [
            'subject' => 'Game rescheduled on “:name”',
            'line' => 'The game of :date on “:name” was moved to :new_date. You are not registered for the new game: register again if it suits you.',
            'action' => 'See the new game',
        ],
        'suspended' => [
            'subject' => 'Game suspended on “:name”',
            'line' => 'The game of :date on “:name” is suspended: its organizer can no longer access the list, or the list is no longer shared. It will resume if access is restored.',
        ],
        'deleted' => [
            'subject' => 'Game deleted on “:name”',
            'line' => 'The game of :date on “:name” was deleted.',
        ],
        'reminder' => [
            'day' => [
                'subject' => 'Tomorrow: game on “:name”',
                'line' => 'Reminder: the game on “:name” starts on :date.',
            ],
            'hour' => [
                'subject' => 'Within the hour: game on “:name”',
                'line' => 'Reminder: the game on “:name” starts on :date, within the hour.',
            ],
            'link' => 'The link to join it will appear on its page shortly before it starts.',
        ],
        'favorited' => [
            'subject' => ':user added your game on “:name” to their favorites',
            'line' => ':user is following your game of :date on “:name”.',
        ],
        'digest' => [
            'subject' => 'A new player for your game on “:name”|:count new players for your game on “:name”',
            'line' => ':players registered for your game of :date on “:name”.|:players registered for your game of :date on “:name”.',
            'seats' => ':taken of the :capacity seats are now taken.',
        ],
    ],
    'command' => [
        'reminders_sent' => ':count reminder(s) sent.',
        'digests_sent' => ':count game(s) summarized.',
    ],
];
