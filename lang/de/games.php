<?php

declare(strict_types=1);

return [
    'already_registered' => 'Du bist bereits für dieses Spiel angemeldet.',
    'not_registered' => 'Du bist nicht für dieses Spiel angemeldet.',
    'registrations_closed' => 'Die Anmeldungen für dieses Spiel sind geschlossen.',
    'full' => 'Dieses Spiel ist voll.',
    'not_active' => 'Dieses Spiel ist vorbei oder abgesagt.',
    'started' => 'Das Spiel hat begonnen: Datum, Ort und Regeln ändern sich nicht mehr.',
    'not_started' => 'Das Spiel hat noch nicht begonnen: Sag es stattdessen ab.',
    'organizer_stays' => 'Der Organisator eines Spiels kann es nicht verlassen. Sage es stattdessen ab.',
    'organizer_only' => 'Nur der Organisator des Spiels kann dies tun.',
    'share_public' => 'Ein öffentliches Spiel braucht keinen Teilen-Link: Alle können es sehen.',
    'link_not_yet' => 'Der Link kann ab :minutes Minuten vor Beginn des Spiels bis zu seinem Ende veröffentlicht werden.',
    'play' => [
        'not_open' => 'Der Raum dieses Spiels ist nicht geöffnet.',
        'anonymous_player' => 'Spieler :number',
        'cannot_launch' => 'Das Spiel beginnt, sobald zwei Spieler im Raum sind.',
        'cannot_pause' => 'Das Spiel kann nur pausiert werden, während es läuft.',
        'not_paused' => 'Das Spiel ist nicht pausiert.',
        'no_words' => 'Die Gruppen dieses Spiels haben kein Wort zum Zeichnen.',
        'not_choosing' => 'Dieses Wort kann nicht mehr gewählt werden.',
        'drawing_refused' => 'Diese Zeichnung kann nicht mehr gesendet werden.',
        'excluded' => 'Du wurdest aus dem Raum dieses Spiels ausgeschlossen.',
        'cannot_exclude' => 'Dieser Spieler kann nicht mehr ausgeschlossen werden.',
        'excluded_spectator' => 'Du wurdest von den Zuschauern dieses Spiels ausgeschlossen.',
        'read_only_spectator' => 'Du schaust diesen Raum nur lesend zu: Du kannst nicht kommentieren.',
        'cannot_exclude_spectator' => 'Dieser Zuschauer kann nicht mehr ausgeschlossen werden.',
        'cannot_report' => 'Diese Zeichnung kann nicht mehr gemeldet werden.',
    ],
    'validation' => [
        'period_too_long' => 'Der Zeitraum darf nicht länger als :days Tage sein.',
        'in_the_past' => 'Das Spiel muss in der Zukunft beginnen.',
        'ends_in_past' => 'Das Spiel wäre schon vorbei: Wähle eine längere Dauer.',
        'too_far' => 'Ein Spiel kann höchstens :months Monate im Voraus geplant werden.',
        'too_many' => 'Du organisierst bereits :max bevorstehende Spiele. Warte, bis eines endet, oder sage eines ab.',
        'fewer_seats_than_players' => 'Es sind bereits :min Spieler angemeldet: Das Spiel braucht mindestens so viele Plätze.',
        'skribbl_url' => 'Füge den Link deines Skribbl.io-Raums ein, z. B. https://skribbl.io/?AbCd1234.',
        'room_url' => 'Füge die vollständige Adresse des Raums ein, die mit https:// beginnt.',
        'word_group_not_found' => 'Eine der Gruppen existiert nicht oder du kannst sie nicht sehen.',
        'word_group_wrong_language' => 'Die Gruppe „:name“ ist auf :group_language, das Spiel aber auf :language.',
    ],
    'generated_title' => [
        'title' => ':when: :groups',
        'moments' => [
            'morning' => 'Vormittag',
            'noon' => 'Mittagspause',
            'afternoon' => 'Nachmittag',
            'evening' => 'Abend',
            'night' => 'Nachtschicht',
        ],
        'two' => ':first und :second',
        'two_and_others' => '{1} :first, :second und :n weiteres|[2,*] :first, :second und :n weitere',
        'one_and_others' => '{1} :first und :n weiteres|[2,*] :first und :n weitere',
    ],
    'calendar' => [
        'title' => [
            'gribouille' => 'Gribouille-Spiel: :name',
            'skribbl' => 'Skribbl.io-Spiel: :name',
            'other' => 'Zeichenspiel: :name',
        ],
        'description' => [
            'gribouille' => 'Der Raum des Spiels öffnet sich kurz vor Beginn auf seiner Seite: :url',
            'skribbl' => 'Der Link zum Spiel ist kurz vor Beginn auf seiner Seite verfügbar: :url',
            'other' => 'Der Link zum Spiel ist kurz vor Beginn auf seiner Seite verfügbar: :url',
        ],
    ],
    'mail' => [
        'greeting' => 'Hallo :name,',
        'open' => 'Spiel ansehen',
        'outro' => 'In deinen E-Mail-Einstellungen kannst du wählen, welche E-Mails du erhältst.',
        'link_published' => [
            'subject' => 'Das Spiel „:name“ öffnet',
            'line' => 'Der Organisator des Spiels „:name“ am :date hat den Link zur Teilnahme veröffentlicht.',
            'action' => 'Am Spiel teilnehmen',
        ],
        'link_missing' => [
            'subject' => 'Veröffentliche den Link deines Spiels „:name“',
            'line' => 'Dein Spiel „:name“ am :date beginnt in einer Stunde und sein Link ist noch nicht veröffentlicht: Veröffentliche ihn auf der Seite zur Verwaltung des Spiels, damit die Spieler beitreten können.',
            'action' => 'Link veröffentlichen',
        ],
        'room_opened' => [
            'subject' => 'Der Raum des Spiels „:name“ ist geöffnet',
            'line' => 'Der Raum des Spiels „:name“ am :date ist geöffnet: Betritt ihn, um zu spielen.',
            'action' => 'Raum betreten',
        ],
        'overtime' => [
            'subject' => 'Dein Spiel „:name“ dauert länger als geplant',
            'line' => 'Dein Spiel „:name“ am :date sollte voraussichtlich um :time enden. Beende es auf seiner Seite, sobald es vorbei ist: Bis dahin läuft es weiter, höchstens :hours Stunden nach dem geplanten Ende.',
        ],
        'full' => [
            'subject' => 'Dein Spiel „:name“ ist voll',
            'line' => 'Alle :capacity Plätze deines Spiels „:name“ am :date sind belegt.',
        ],
        'cancelled' => [
            'subject' => 'Spiel „:name“ abgesagt',
            'line' => 'Das Spiel „:name“ am :date wurde von seinem Organisator abgesagt.',
        ],
        'rescheduled' => [
            'subject' => 'Spiel „:name“ verschoben',
            'line' => 'Das Spiel „:name“ am :date wurde auf :new_date verschoben. Du bist für das neue Spiel nicht angemeldet: Melde dich erneut an, wenn es dir passt.',
            'action' => 'Neues Spiel ansehen',
        ],
        'deleted' => [
            'subject' => 'Spiel „:name“ gelöscht',
            'line' => 'Das Spiel „:name“ am :date wurde gelöscht.',
        ],
        'reminder' => [
            'day' => [
                'subject' => 'Morgen: Spiel „:name“',
                'line' => 'Erinnerung: Das Spiel „:name“ beginnt am :date.',
            ],
            'hour' => [
                'subject' => 'Innerhalb der nächsten Stunde: Spiel „:name“',
                'line' => 'Erinnerung: Das Spiel „:name“ beginnt am :date, innerhalb der nächsten Stunde.',
            ],
            'link' => 'Der Link zur Teilnahme erscheint kurz vor Beginn auf seiner Seite.',
        ],
        'digest' => [
            'subject' => 'Ein neuer Spieler für dein Spiel „:name“|:count neue Spieler für dein Spiel „:name“',
            'line' => ':players hat sich für dein Spiel „:name“ am :date angemeldet.|:players haben sich für dein Spiel „:name“ am :date angemeldet.',
            'seats' => ':taken der :capacity Plätze sind jetzt belegt.',
            'subject_changes' => 'Änderungen bei den Spielern deines Spiels „:name“',
            'left' => ':left hat dein Spiel verlassen.|:left haben dein Spiel verlassen.',
        ],
        'alert_matched' => [
            'subject' => 'Neues Spiel passend zu deinem Alarm: „:name“',
            'line' => 'Ein neues bevorstehendes Spiel „:name“ am :date passt zu deinem gespeicherten Alarm.',
        ],
    ],
    'alerts' => [
        'channel_required' => 'Wähle mindestens eine Benachrichtigungsart (In-App-Benachrichtigung oder E-Mail).',
        'limit_reached' => 'Du kannst höchstens :max Spielalarme speichern.',
        'upcoming_only' => 'Spielalarme können nur für bevorstehende Spiele erstellt werden.',
    ],
    'command' => [
        'reminders_sent' => ':count Erinnerung(en) gesendet.',
        'digests_sent' => ':count Spiel(e) zusammengefasst.',
        'overtime_notices_sent' => ':count Organisator(en) benachrichtigt.',
    ],
];
