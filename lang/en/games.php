<?php

declare(strict_types=1);

return [
    'already_registered' => 'You are already registered for this game.',
    'not_registered' => 'You are not registered for this game.',
    'registrations_closed' => 'Registrations for this game are closed.',
    'full' => 'This game is full.',
    'not_active' => 'This game is over or cancelled.',
    'started' => 'The game has started: its date, place and rules no longer change.',
    'not_started' => 'The game has not started yet: cancel it instead.',
    'organizer_stays' => 'The organizer of a game cannot leave it. Cancel it instead.',
    'organizer_only' => 'Only the organizer of the game can do this.',
    'share_public' => 'A public game needs no share link: everyone can see it.',
    'link_not_yet' => 'The link can be published from :minutes minutes before the start of the game until its end.',
    'play' => [
        'not_open' => 'The room of this game is not open.',
        'anonymous_player' => 'Player :number',
        'cannot_launch' => 'The game starts once two players are in the room.',
        'cannot_pause' => 'The game can only be paused while it is being played.',
        'not_paused' => 'The game is not paused.',
        'no_words' => 'The groups of this game have no word to draw.',
        'not_choosing' => 'This word can no longer be chosen.',
        'drawing_refused' => 'This drawing can no longer be sent.',
        'excluded' => 'You were excluded from the room of this game.',
        'cannot_exclude' => 'This player can no longer be excluded.',
        'excluded_spectator' => 'You were excluded from the spectators of this game.',
        'read_only_spectator' => 'You watch this room read-only: you cannot comment.',
        'cannot_exclude_spectator' => 'This spectator can no longer be excluded.',
        'cannot_report' => 'This drawing can no longer be reported.',
        'cannot_submit_step' => 'This step can no longer be updated.',
        'cannot_start_round' => 'A new round requires at least three connected players and words in the game.',
        'cannot_submit_stroke' => 'This stroke can no longer be submitted.',
        'cannot_vote' => 'You cannot vote for this player right now.',
        'cannot_guess' => 'You cannot submit a guess right now.',
        'cannot_start_impostor_round' => 'A new round requires at least four connected players and words in the game.',
    ],
    'validation' => [
        'period_too_long' => 'The period cannot last more than :days days.',
        'in_the_past' => 'The game must start in the future.',
        'ends_in_past' => 'The game would already be over: choose a longer duration.',
        'too_far' => 'A game can be planned at most :months months ahead.',
        'too_many' => 'You already organize :max games to come. Wait for one of them to end, or cancel one.',
        'fewer_seats_than_players' => ':min players are already registered: the game needs at least as many seats.',
        'skribbl_url' => 'Paste the link of your Skribbl.io room, such as https://skribbl.io/?AbCd1234.',
        'room_url' => 'Paste the full address of the room, starting with https://.',
        'word_group_not_found' => 'One of the groups does not exist or you cannot see it.',
        'word_group_wrong_language' => 'The group “:name” is in :group_language, whereas the game is in :language.',
    ],
    'generated_title' => [
        'title' => ':when: :groups',
        'moments' => [
            'morning' => 'Morning',
            'noon' => 'Lunch break',
            'afternoon' => 'Afternoon',
            'evening' => 'Evening',
            'night' => 'Late night',
        ],
        'two' => ':first and :second',
        'two_and_others' => '{1} :first, :second and :n other|[2,*] :first, :second and :n others',
        'one_and_others' => '{1} :first and :n other|[2,*] :first and :n others',
    ],
    'calendar' => [
        'title' => [
            'gribouille' => 'Gribouille game: :name',
            'skribbl' => 'Skribbl.io game: :name',
            'other' => 'Drawing game: :name',
        ],
        'description' => [
            'gribouille' => 'The room of the game opens on its page shortly before it starts: :url',
            'skribbl' => 'The link to the game will be available on its page shortly before it starts: :url',
            'other' => 'The link to the game will be available on its page shortly before it starts: :url',
        ],
    ],
    'mail' => [
        'greeting' => 'Hello :name,',
        'open' => 'See the game',
        'outro' => 'You can choose which emails you receive in your email settings.',
        'link_published' => [
            'subject' => 'The game “:name” is opening',
            'line' => 'The organizer of the game “:name” of :date published the link to join it.',
            'action' => 'Join the game',
        ],
        'link_missing' => [
            'subject' => 'Publish the link of your game “:name”',
            'line' => 'Your game “:name” of :date starts in an hour and its link is not published yet: publish it on the page managing the game, so that its players can join it.',
            'action' => 'Publish the link',
        ],
        'room_opened' => [
            'subject' => 'The room of the game “:name” is open',
            'line' => 'The room of the game “:name” of :date is open: enter it to play.',
            'action' => 'Enter the room',
        ],
        'overtime' => [
            'subject' => 'Your game “:name” is running past its estimated end',
            'line' => 'Your game “:name” of :date was expected to end at :time. Once it is over, end it from its page: it stays ongoing until then, at most :hours hours after its estimated end.',
        ],
        'full' => [
            'subject' => 'Your game “:name” is full',
            'line' => 'All :capacity seats of your game “:name” of :date are taken.',
        ],
        'cancelled' => [
            'subject' => 'Game “:name” cancelled',
            'line' => 'The game “:name” of :date was cancelled by its organizer.',
        ],
        'rescheduled' => [
            'subject' => 'Game “:name” rescheduled',
            'line' => 'The game “:name” of :date was moved to :new_date. You are not registered for the new game: register again if it suits you.',
            'action' => 'See the new game',
        ],
        'deleted' => [
            'subject' => 'Game “:name” deleted',
            'line' => 'The game “:name” of :date was deleted.',
        ],
        'reminder' => [
            'day' => [
                'subject' => 'Tomorrow: game “:name”',
                'line' => 'Reminder: the game “:name” starts on :date.',
            ],
            'hour' => [
                'subject' => 'Within the hour: game “:name”',
                'line' => 'Reminder: the game “:name” starts on :date, within the hour.',
            ],
            'link' => 'The link to join it will appear on its page shortly before it starts.',
        ],
        'digest' => [
            'subject' => 'A new player for your game “:name”|:count new players for your game “:name”',
            'line' => ':players registered for your game “:name” of :date.|:players registered for your game “:name” of :date.',
            'seats' => ':taken of the :capacity seats are now taken.',
            'subject_changes' => 'Changes among the players of your game “:name”',
            'left' => ':left left your game.|:left left your game.',
        ],
        'alert_matched' => [
            'subject' => 'New game matching your alert: “:name”',
            'line' => 'A new upcoming game “:name” starting on :date matches your saved alert.',
        ],
    ],
    'alerts' => [
        'channel_required' => 'Choose at least one way to be notified (in-app notification or email).',
        'limit_reached' => 'You can save at most :max game alerts.',
        'upcoming_only' => 'Game alerts can only be created for upcoming games.',
    ],
    'command' => [
        'reminders_sent' => ':count reminder(s) sent.',
        'digests_sent' => ':count game(s) summarized.',
        'overtime_notices_sent' => ':count organizer(s) told.',
    ],
];
