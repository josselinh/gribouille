<?php

declare(strict_types=1);

return [
    'already_registered' => 'Vous êtes déjà inscrit à cette partie.',
    'not_registered' => 'Vous n’êtes pas inscrit à cette partie.',
    'registrations_closed' => 'Les inscriptions à cette partie sont closes.',
    'full' => 'Cette partie est complète.',
    'not_active' => 'Cette partie est terminée ou annulée.',
    'started' => 'La partie a commencé : sa date, son lieu et ses règles ne changent plus.',
    'not_started' => 'La partie n’a pas encore commencé : annulez-la plutôt.',
    'organizer_stays' => 'L’organisateur d’une partie ne peut pas s’en désinscrire. Annulez-la plutôt.',
    'organizer_only' => 'Seul l’organisateur de la partie peut faire cela.',
    'share_public' => 'Une partie publique n’a pas besoin de lien de partage : tout le monde peut la voir.',
    'link_not_yet' => 'Le lien peut être publié de :minutes minutes avant le début de la partie jusqu’à sa fin.',
    'play' => [
        'not_open' => 'Le salon de cette partie n’est pas ouvert.',
        'anonymous_player' => 'Joueur :number',
        'cannot_launch' => 'La partie commence dès que deux joueurs sont dans le salon.',
        'cannot_pause' => 'La partie ne peut être mise en pause que pendant qu’elle se joue.',
        'not_paused' => 'La partie n’est pas en pause.',
        'no_words' => 'Les groupes de cette partie n’ont aucun mot à dessiner.',
        'not_choosing' => 'Ce mot ne peut plus être choisi.',
        'drawing_refused' => 'Ce dessin ne peut plus être envoyé.',
        'excluded' => 'Vous avez été exclu du salon de cette partie.',
        'cannot_exclude' => 'Ce joueur ne peut plus être exclu.',
        'excluded_spectator' => 'Vous avez été exclu des spectateurs de cette partie.',
        'read_only_spectator' => 'Vous regardez cette salle en lecture seule : vous ne pouvez pas commenter.',
        'cannot_exclude_spectator' => 'Ce spectateur ne peut plus être exclu.',
        'cannot_report' => 'Ce dessin ne peut plus être signalé.',
    ],
    'validation' => [
        'period_too_long' => 'La période ne peut pas dépasser :days jours.',
        'in_the_past' => 'La partie doit commencer dans le futur.',
        'ends_in_past' => 'La partie serait déjà terminée : choisissez une durée plus longue.',
        'too_far' => 'Une partie se planifie au plus :months mois à l’avance.',
        'too_many' => 'Vous organisez déjà :max parties à venir. Attendez que l’une d’elles se termine, ou annulez-en une.',
        'fewer_seats_than_players' => ':min joueurs sont déjà inscrits : la partie doit avoir au moins autant de places.',
        'skribbl_url' => 'Collez le lien de votre salon Skribbl.io, par exemple https://skribbl.io/?AbCd1234.',
        'room_url' => 'Collez l’adresse complète du salon, qui commence par https://.',
        'word_group_not_found' => 'L’un des groupes n’existe pas ou vous ne pouvez pas le voir.',
        'word_group_wrong_language' => 'Le groupe « :name » est en :group_language, alors que la partie est en :language.',
    ],
    'generated_title' => [
        'title' => ':when :groups',
        'moments' => [
            'morning' => 'Matinée',
            'noon' => 'Pause de midi',
            'afternoon' => 'Après-midi',
            'evening' => 'Soirée',
            'night' => 'Nuit blanche',
        ],
        'two' => ':first et :second',
        'two_and_others' => '{1} :first, :second et :n autre|[2,*] :first, :second et :n autres',
        'one_and_others' => '{1} :first et :n autre|[2,*] :first et :n autres',
    ],
    'calendar' => [
        'title' => [
            'gribouille' => 'Partie sur Gribouille : :name',
            'skribbl' => 'Partie de Skribbl.io : :name',
            'other' => 'Partie de dessin : :name',
        ],
        'description' => [
            'gribouille' => 'Le salon de la partie s’ouvre sur sa page peu avant son début : :url',
            'skribbl' => 'Le lien vers la partie sera disponible sur sa page peu avant son début : :url',
            'other' => 'Le lien vers la partie sera disponible sur sa page peu avant son début : :url',
        ],
    ],
    'mail' => [
        'greeting' => 'Bonjour :name,',
        'open' => 'Voir la partie',
        'outro' => 'Vous pouvez choisir les e-mails que vous recevez dans vos réglages d’e-mails.',
        'link_published' => [
            'subject' => 'La partie « :name » ouvre',
            'line' => 'L’organisateur de la partie « :name » du :date a publié le lien pour la rejoindre.',
            'action' => 'Rejoindre la partie',
        ],
        'link_missing' => [
            'subject' => 'Publiez le lien de votre partie « :name »',
            'line' => 'Votre partie « :name » du :date commence dans une heure et son lien n’est pas encore publié : publiez-le sur la page de gestion de la partie, pour que ses joueurs puissent la rejoindre.',
            'action' => 'Publier le lien',
        ],
        'room_opened' => [
            'subject' => 'Le salon de la partie « :name » est ouvert',
            'line' => 'Le salon de la partie « :name » du :date est ouvert : entrez-y pour jouer.',
            'action' => 'Entrer dans le salon',
        ],
        'overtime' => [
            'subject' => 'Votre partie « :name » dépasse sa fin estimée',
            'line' => 'Votre partie « :name » du :date devait normalement se terminer à :time. Une fois finie, terminez-la depuis sa page : elle reste en cours jusque-là, au plus :hours heures après sa fin estimée.',
        ],
        'full' => [
            'subject' => 'Votre partie « :name » est complète',
            'line' => 'Les :capacity places de votre partie « :name » du :date sont prises.',
        ],
        'cancelled' => [
            'subject' => 'Partie « :name » annulée',
            'line' => 'La partie « :name » du :date a été annulée par son organisateur.',
        ],
        'rescheduled' => [
            'subject' => 'Partie « :name » reprogrammée',
            'line' => 'La partie « :name » du :date a été déplacée au :new_date. Vous n’êtes pas inscrit à la nouvelle partie : inscrivez-vous à nouveau si elle vous convient.',
            'action' => 'Voir la nouvelle partie',
        ],
        'deleted' => [
            'subject' => 'Partie « :name » supprimée',
            'line' => 'La partie « :name » du :date a été supprimée.',
        ],
        'reminder' => [
            'day' => [
                'subject' => 'Demain : partie « :name »',
                'line' => 'Rappel : la partie « :name » commence le :date.',
            ],
            'hour' => [
                'subject' => 'Dans l’heure : partie « :name »',
                'line' => 'Rappel : la partie « :name » commence le :date, dans moins d’une heure.',
            ],
            'link' => 'Le lien pour la rejoindre apparaîtra sur sa page peu avant son début.',
        ],
        'digest' => [
            'subject' => 'Un nouveau joueur pour votre partie « :name »|:count nouveaux joueurs pour votre partie « :name »',
            'line' => ':players s’est inscrit à votre partie « :name » du :date.|:players se sont inscrits à votre partie « :name » du :date.',
            'seats' => ':taken places sur :capacity sont maintenant prises.',
            'subject_changes' => 'Du changement parmi les joueurs de votre partie « :name »',
            'left' => ':left a quitté votre partie.|:left ont quitté votre partie.',
        ],
        'alert_matched' => [
            'subject' => 'Nouvelle partie correspondant à votre alerte : « :name »',
            'line' => 'Une nouvelle partie à venir « :name » commençant le :date correspond à votre alerte enregistrée.',
        ],
    ],
    'alerts' => [
        'channel_required' => 'Choisissez au moins un moyen d’être prévenu (notification dans l’application ou e-mail).',
        'limit_reached' => 'Vous pouvez enregistrer au maximum :max alertes de partie.',
        'upcoming_only' => 'Les alertes ne peuvent être créées que pour les parties à venir.',
    ],
    'command' => [
        'reminders_sent' => ':count rappel(s) envoyé(s).',
        'digests_sent' => ':count partie(s) récapitulée(s).',
        'overtime_notices_sent' => ':count organisateur(s) prévenu(s).',
    ],
];
