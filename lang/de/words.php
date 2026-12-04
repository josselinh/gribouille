<?php

declare(strict_types=1);

return [
    'name_contains_comma' => 'Ein Wort darf kein Komma enthalten: Skribbl.io verwendet es als Trennzeichen.',
    'name_too_long' => 'Ein Wort darf nicht länger als :max Zeichen sein.',
    'name_taken' => 'Dieses Wort ist bereits in der Gruppe.',
    'name_required' => 'Gib ein Wort ein.',
    'name_repeated' => 'Du hast dieses Wort mehrmals eingegeben.',
    'no_longer_in_group' => 'Dieses Wort ist nicht mehr in der Gruppe.',
    'add' => [
        'required' => 'Gib mindestens ein Wort ein.',
        'max' => 'Du kannst höchstens :max Wörter auf einmal hinzufügen.',
    ],
    'update' => [
        'required' => 'Ändere mindestens ein Wort.',
        'max' => 'Du kannst höchstens :max Wörter auf einmal ändern.',
    ],
    'delete' => [
        'required' => 'Wähle mindestens ein Wort aus.',
        'max' => 'Du kannst höchstens :max Wörter auf einmal löschen.',
        'no_longer_in_group' => 'Eines der ausgewählten Wörter ist nicht mehr in der Gruppe.',
    ],
];
