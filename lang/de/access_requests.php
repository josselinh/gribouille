<?php

declare(strict_types=1);

return [
    'already_decided' => 'Diese Anfrage wurde bereits bearbeitet.',

    'not_shareable' => [
        'word_group' => 'Mache die Gruppe privat oder öffne sie für Beiträge zugelassener Personen, um diese Anfrage anzunehmen.',
        'group_collection' => 'Mache die Sammlung privat oder öffne sie für Beiträge zugelassener Personen, um diese Anfrage anzunehmen.',
    ],

    /*
     * Names the requested item after "access" or "contribute".
     */
    'target' => [
        'word_group' => 'zur Gruppe „:name“',
        'group_collection' => 'zur Sammlung „:name“',
        'hidden_word_group' => 'zu einer privaten Gruppe',
    ],

    'mail' => [
        'greeting' => 'Hallo :name,',
        'open' => 'Öffnen',
        'requested' => [
            'access' => ':requester bittet um Zugriff :target',
            'contribution' => ':requester möchte beitragen :target',
            'action' => 'Anfrage ansehen',
            'outro' => 'Auf dieser Seite kannst du die Anfrage annehmen oder ablehnen.',
        ],
        'access_accepted' => [
            'subject' => 'Zugriff gewährt :target',
            'line' => ':creator hat dir Zugriff gewährt :target.',
        ],
        'access_refused' => [
            'subject' => 'Zugriffsanfrage abgelehnt',
            'line' => ':creator hat deine Zugriffsanfrage abgelehnt :target.',
        ],
        'contribution_accepted' => [
            'subject' => 'Du kannst beitragen :target',
            'line' => ':creator erlaubt dir, beizutragen :target.',
        ],
        'contribution_refused' => [
            'subject' => 'Beitragsanfrage abgelehnt',
            'line' => ':creator hat deine Anfrage, beizutragen, abgelehnt :target.',
        ],
        'share_type' => [
            'view' => [
                'word_group' => 'Teilen zum Ansehen: Du kannst die Gruppe sehen und ihre Wörter exportieren. Ihr Ersteller kann dir später Beiträge erlauben.',
                'group_collection' => 'Teilen zum Ansehen: Du kannst die Sammlung sehen und ihre Wörter exportieren. Ihr Ersteller kann dir später Beiträge erlauben.',
            ],
            'full' => [
                'word_group' => 'Vollständiges Teilen: Solange die Gruppe für Beiträge offen ist, kannst du alle ihre Wörter bearbeiten und löschen, auch die anderer.',
                'group_collection' => 'Vollständiges Teilen: Solange die Sammlung für Beiträge offen ist, kannst du alle ihre Gruppen entfernen, auch die von anderen hinzugefügten.',
            ],
            'partial' => [
                'word_group' => 'Teilweises Teilen: Du kannst nur deine eigenen Wörter bearbeiten und löschen.',
                'group_collection' => 'Teilweises Teilen: Du kannst nur die von dir hinzugefügten Gruppen entfernen.',
            ],
        ],
        'share_type_changed' => [
            'subject' => [
                'word_group' => 'Dein Teilen der Gruppe „:name“ hat sich geändert',
                'group_collection' => 'Dein Teilen der Sammlung „:name“ hat sich geändert',
            ],
            'line' => [
                'word_group' => ':creator hat dein Teilen der Gruppe „:name“ geändert.',
                'group_collection' => ':creator hat dein Teilen der Sammlung „:name“ geändert.',
            ],
        ],
    ],
];
