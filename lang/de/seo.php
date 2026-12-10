<?php

declare(strict_types=1);

return [
    'site_name' => 'Gribouille',
    'description' => 'Erstelle deine eigenen Wortlisten für Skribbl.io, allein oder gemeinsam, stelle sie dann zu einem Spiel zusammen und kopiere seine Wörter in deinen Skribbl.io-Raum.',
    'explore' => [
        'title' => 'Entdecken',
        'description' => 'Durchstöbere die von der Community geteilten Wortlisten und exportiere sie für deine Skribbl.io-Spiele.',
    ],
    'privacy' => [
        'title' => 'Datenschutzerklärung',
        'description' => 'Welche Daten Gribouille über dich speichert, warum und wie du sie löschst.',
    ],
    'word_group' => [
        'description' => 'Eine Liste mit einem Wort für Skribbl.io: :words|Eine Liste mit :count Wörtern für Skribbl.io: :words',
    ],
    'group_collection' => [
        'description' => 'Eine Sammlung mit einer Wortgruppe für Skribbl.io: :groups|Eine Sammlung mit :count Wortgruppen für Skribbl.io: :groups',
    ],
    'game' => [
        'title' => [
            'gribouille' => 'Gribouille-Spiel: :name',
            'skribbl' => 'Skribbl.io-Spiel: :name',
            'other' => 'Zeichenspiel: :name',
        ],
        'description' => [
            'gribouille' => 'Das Gribouille-Spiel „:name“, :date. Melde dich an, um in seinem Raum zu spielen.',
            'skribbl' => 'Das Skribbl.io-Spiel „:name“, :date. Melde dich an, um den Link zu erhalten, sobald es öffnet.',
            'other' => 'Das Zeichenspiel „:name“, :date. Melde dich an, um den Link zu erhalten, sobald es öffnet.',
        ],
    ],
];
