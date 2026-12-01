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
];
