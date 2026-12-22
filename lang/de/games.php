<?php

declare(strict_types=1);

return [
    'already_registered' => 'Du bist bereits für dieses Spiel angemeldet.',
    'not_registered' => 'Du bist nicht für dieses Spiel angemeldet.',
    'registrations_closed' => 'Die Anmeldungen für dieses Spiel sind geschlossen.',
    'full' => 'Dieses Spiel ist voll.',
    'not_active' => 'Dieses Spiel ist vorbei oder abgesagt.',
    'started' => 'Das Spiel hat begonnen: Datum und Regeln ändern sich nicht mehr.',
    'not_started' => 'Das Spiel hat noch nicht begonnen: Sag es stattdessen ab.',
    'organizer_stays' => 'Der Organisator eines Spiels kann es nicht verlassen. Sage es stattdessen ab.',
    'organizer_only' => 'Nur der Organisator des Spiels kann dies tun.',
    'has_other_players' => 'Es sind bereits andere Spieler für dieses Spiel angemeldet: Gib stattdessen die Rolle weiter.',
    'no_other_player' => 'Es gibt keinen anderen Spieler, an den dieses Spiel übergeben werden kann.',
    'share_public' => 'Ein öffentliches Spiel braucht keinen Teilen-Link: Alle können es sehen.',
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
        'cannot_submit_step' => 'Dieser Schritt kann nicht mehr geändert werden.',
        'cannot_start_round' => 'Eine neue Runde erfordert mindestens drei verbundene Spieler und Wörter im Spiel.',
        'cannot_submit_stroke' => 'Dieser Strich kann nicht mehr gesendet werden.',
        'cannot_vote' => 'Du kannst gerade nicht für diesen Spieler abstimmen.',
        'cannot_guess' => 'Du kannst gerade keinen Tipp abgeben.',
        'cannot_start_impostor_round' => 'Eine neue Runde erfordert mindestens drei verbundene Spieler und Wörter im Spiel.',
    ],
    'validation' => [
        'period_too_long' => 'Der Zeitraum darf nicht länger als :days Tage sein.',
        'in_the_past' => 'Das Spiel muss in der Zukunft beginnen.',
        'ends_in_past' => 'Das Spiel wäre schon vorbei: Wähle eine längere Dauer.',
        'too_far' => 'Ein Spiel kann höchstens :months Monate im Voraus geplant werden.',
        'too_many' => 'Du organisierst bereits :max bevorstehende Spiele. Warte, bis eines endet, oder sage eines ab.',
        'fewer_seats_than_players' => 'Es sind bereits :min Spieler angemeldet: Das Spiel braucht mindestens so viele Plätze.',
        'schedule_locked_by_players' => 'Ein anderer Spieler ist bereits angemeldet: Datum und Dauer können nicht mehr geändert werden.',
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
        'title' => 'Gribouille-Spiel: :name',
        'description' => 'Der Raum des Spiels öffnet sich kurz vor Beginn auf seiner Seite: :url',
    ],
    'mail' => [
        'greeting' => 'Hallo :name,',
        'open' => 'Spiel ansehen',
        'outro' => 'In deinen E-Mail-Einstellungen kannst du wählen, welche E-Mails du erhältst.',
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
        'organizer_transferred' => [
            'subject' => 'Du organisierst jetzt „:name“',
            'line' => ':previous hat das Spiel „:name“ am :date verlassen und dir die Organisation übergeben.',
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
