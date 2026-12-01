<?php

declare(strict_types=1);

return [
    'not_allowed_on_private_item' => 'Impossible de planifier une partie sur un élément que seul son créateur peut voir. Rendez-le public ou ouvrez-le aux contributions d’abord.',
    'already_registered' => 'Vous êtes déjà inscrit à cette partie.',
    'not_registered' => 'Vous n’êtes pas inscrit à cette partie.',
    'registrations_closed' => 'Les inscriptions à cette partie sont closes.',
    'full' => 'Cette partie est complète.',
    'not_active' => 'Cette partie est terminée ou annulée.',
    'organizer_stays' => 'L’organisateur d’une partie ne peut pas s’en désinscrire. Annulez-la plutôt.',
    'organizer_only' => 'Seul l’organisateur de la partie peut faire cela.',
    'link_not_yet' => 'Le lien peut être publié de :minutes minutes avant le début de la partie jusqu’à sa fin.',
    'validation' => [
        'in_the_past' => 'La partie doit commencer dans le futur.',
        'too_far' => 'Une partie se planifie au plus :months mois à l’avance.',
        'too_many' => 'Vous organisez déjà :max parties à venir. Attendez que l’une d’elles se termine, ou annulez-en une.',
        'skribbl_url' => 'Collez le lien de votre salon Skribbl.io, par exemple https://skribbl.io/?AbCd1234.',
    ],
    'calendar' => [
        'title' => 'Partie de Skribbl.io : :name',
        'description' => 'Le lien vers la partie sera disponible sur sa page peu avant son début : :url',
    ],
    'mail' => [
        'greeting' => 'Bonjour :name,',
        'open' => 'Voir la partie',
        'outro' => 'Vous pouvez choisir les emails que vous recevez dans vos préférences.',
        'link_published' => [
            'subject' => 'La partie sur « :name » ouvre',
            'line' => 'L’organisateur de la partie du :date sur « :name » a publié le lien pour la rejoindre.',
            'action' => 'Rejoindre la partie',
        ],
        'cancelled' => [
            'subject' => 'Partie annulée sur « :name »',
            'line' => 'La partie du :date sur « :name » a été annulée par son organisateur.',
        ],
        'rescheduled' => [
            'subject' => 'Partie reprogrammée sur « :name »',
            'line' => 'La partie du :date sur « :name » a été déplacée au :new_date. Vous n’êtes pas inscrit à la nouvelle partie : inscrivez-vous à nouveau si elle vous convient.',
            'action' => 'Voir la nouvelle partie',
        ],
        'suspended' => [
            'subject' => 'Partie suspendue sur « :name »',
            'line' => 'La partie du :date sur « :name » est suspendue : son organisateur n’a plus accès à la liste, ou la liste n’est plus partagée. Elle reprendra si l’accès est rétabli.',
        ],
        'deleted' => [
            'subject' => 'Partie supprimée sur « :name »',
            'line' => 'La partie du :date sur « :name » a été supprimée.',
        ],
        'reminder' => [
            'day' => [
                'subject' => 'Demain : partie sur « :name »',
                'line' => 'Rappel : la partie sur « :name » commence le :date.',
            ],
            'hour' => [
                'subject' => 'Dans l’heure : partie sur « :name »',
                'line' => 'Rappel : la partie sur « :name » commence le :date, dans moins d’une heure.',
            ],
            'link' => 'Le lien pour la rejoindre apparaîtra sur sa page peu avant son début.',
        ],
        'favorited' => [
            'subject' => ':user a mis votre partie sur « :name » en favoris',
            'line' => ':user suit votre partie du :date sur « :name ».',
        ],
        'digest' => [
            'subject' => 'Un nouveau joueur pour votre partie sur « :name »|:count nouveaux joueurs pour votre partie sur « :name »',
            'line' => ':players s’est inscrit à votre partie du :date sur « :name ».|:players se sont inscrits à votre partie du :date sur « :name ».',
            'seats' => ':taken places sur :capacity sont maintenant prises.',
        ],
    ],
    'command' => [
        'reminders_sent' => ':count rappel(s) envoyé(s).',
        'digests_sent' => ':count partie(s) récapitulée(s).',
    ],
];
