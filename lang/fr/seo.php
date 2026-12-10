<?php

declare(strict_types=1);

return [
    'site_name' => 'Gribouille',
    'description' => 'Créez vos listes de mots personnalisés pour Skribbl.io, seul ou à plusieurs, puis réunissez-les dans une partie et copiez ses mots dans votre salon Skribbl.io.',
    'explore' => [
        'title' => 'Explorer',
        'description' => 'Parcourez les listes de mots partagées par la communauté et exportez-les pour vos parties de Skribbl.io.',
    ],
    'privacy' => [
        'title' => 'Politique de confidentialité',
        'description' => 'Les données que Gribouille conserve à votre sujet, pourquoi, et comment les supprimer.',
    ],
    'word_group' => [
        'description' => 'Liste d’un mot à exporter pour Skribbl.io : :words|Liste de :count mots à exporter pour Skribbl.io : :words',
    ],
    'group_collection' => [
        'description' => 'Collection d’un groupe de mots pour Skribbl.io : :groups|Collection de :count groupes de mots pour Skribbl.io : :groups',
    ],
    'game' => [
        'title' => [
            'gribouille' => 'Partie sur Gribouille : :name',
            'skribbl' => 'Partie de Skribbl.io : :name',
            'other' => 'Partie de dessin : :name',
        ],
        'description' => [
            'gribouille' => 'La partie sur Gribouille « :name », le :date. Inscrivez-vous pour jouer dans son salon.',
            'skribbl' => 'La partie de Skribbl.io « :name », le :date. Inscrivez-vous pour recevoir le lien à son ouverture.',
            'other' => 'La partie de dessin « :name », le :date. Inscrivez-vous pour recevoir le lien à son ouverture.',
        ],
    ],
];
