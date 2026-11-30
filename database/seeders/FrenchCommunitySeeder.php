<?php

namespace Database\Seeders;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\Visibility;

/**
 * The French-speaking community, seeded after the English one, whose bilingual Chloé writes "Hiver au Québec".
 * "Super-pouvoirs" is open to its members only, who join in CommunityActivitySeeder; "Anniversaire de Lucie" and
 * "Soirée entre amis" are private and shared there too. "Mes idées en vrac" has fewer words than Skribbl.io
 * needs, and is added by Nathan, its author, to Théo's public collection, whose other viewers do not see it.
 */
class FrenchCommunitySeeder extends CommunitySeeder
{
    protected function language(): Locale
    {
        return Locale::Fr;
    }

    protected function users(): array
    {
        return [
            'camille' => ['name' => 'Camille Martin', 'locale' => InterfaceLocale::Fr],
            'hugo' => ['name' => 'Hugo Bernard', 'locale' => InterfaceLocale::Fr],
            'lea' => ['name' => 'Léa Dubois', 'locale' => InterfaceLocale::Fr],
            'nathan' => ['name' => 'Nathan Moreau', 'locale' => InterfaceLocale::Fr],
            'ines' => ['name' => 'Inès Laurent', 'locale' => InterfaceLocale::Fr],
            'theo' => ['name' => 'Théo Garnier', 'locale' => InterfaceLocale::Fr],
        ];
    }

    protected function wordGroups(): array
    {
        return [
            'Animaux de la ferme' => [
                'author' => 'camille', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 2, 'favorites' => 5,
                'words' => ['vache', 'cochon', 'poule', 'mouton', 'chèvre', 'cheval', 'âne', 'canard', 'oie', 'dindon', 'lapin', 'coq', 'veau', 'agneau', 'poussin', 'taureau', 'chien de berger', 'chat'],
            ],
            'Animaux sauvages' => [
                'author' => 'camille', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 20, 'favorites' => 4,
                'words' => ['lion', 'tigre', 'éléphant', 'girafe', 'zèbre', 'hippopotame', 'rhinocéros', 'gorille', 'crocodile', 'guépard', 'panthère', 'loup', 'ours', 'renard', 'kangourou', 'koala', 'panda', 'chameau', 'autruche', 'flamant rose', 'pingouin', 'phoque', 'baleine', 'requin', 'dauphin', 'pieuvre'],
                'contributions' => ['hugo' => ['paresseux', 'lama'], 'theo' => ['ornithorynque']],
            ],
            'Tout petits mots' => [
                'author' => 'camille', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 120, 'favorites' => 0,
                'words' => ['œuf', 'nez', 'lit', 'feu', 'clé', 'sac', 'bol', 'roi', 'riz', 'pied', 'dé', 'mur', 'vis', 'fil', 'thé', 'zoo'],
            ],
            'Anniversaire de Lucie' => [
                'author' => 'camille', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 5, 'favorites' => 0,
                'words' => ['gâteau', 'bougie', 'ballon', 'cadeau', 'guirlande', 'chapeau pointu', 'confettis', 'piñata', 'clown', 'magicien', 'jus de pomme', 'bonbons', 'chasse au trésor', 'déguisement'],
            ],
            'Fruits et légumes' => [
                'author' => 'hugo', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 5, 'favorites' => 3,
                'words' => ['pomme', 'banane', 'fraise', 'cerise', 'ananas', 'pastèque', 'citron', 'orange', 'poire', 'raisin', 'kiwi', 'mangue', 'carotte', 'tomate', 'poireau', 'courgette', 'aubergine', 'brocoli', 'champignon', 'pomme de terre', 'oignon', 'radis', 'citrouille', 'avocat'],
            ],
            'Desserts' => [
                'author' => 'hugo', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 45, 'favorites' => 1,
                'words' => ['crêpe', 'gaufre', 'éclair', 'macaron', 'tarte', 'mousse au chocolat', 'crème brûlée', 'glace', 'cookie', 'donut', 'cupcake', 'tiramisu', 'meringue', 'beignet', 'brioche', 'profiterole', 'millefeuille', 'clafoutis'],
                'contributions' => ['lea' => ['île flottante']],
            ],
            'Plats du monde' => [
                'author' => 'hugo', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 12, 'favorites' => 2,
                'words' => ['pizza', 'sushi', 'tacos', 'hamburger', 'couscous', 'paella', 'raclette', 'fondue', 'lasagnes', 'ramen', 'kebab', 'croque-monsieur', 'hot-dog', 'quiche', 'ratatouille', 'cassoulet', 'curry', 'nems'],
                'contributions' => ['chloe' => ['poutine', 'tourtière']],
            ],
            'Métiers' => [
                'author' => 'lea', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 1, 'favorites' => 5,
                'words' => ['pompier', 'policier', 'médecin', 'infirmière', 'boulanger', 'facteur', 'astronaute', 'pilote', 'cuisinier', 'professeur', 'vétérinaire', 'plombier', 'électricien', 'jardinier', 'coiffeur', 'dentiste', 'pirate', 'magicien', 'clown', 'détective', 'agriculteur', 'peintre', 'photographe', 'chanteur', 'danseur', 'architecte', 'juge', 'serveur'],
                'contributions' => ['camille' => ['boucher', 'fleuriste'], 'ines' => ['sage-femme']],
            ],
            'Sports' => [
                'author' => 'lea', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 30, 'favorites' => 3,
                'words' => ['football', 'tennis', 'basket', 'rugby', 'natation', 'ski', 'judo', 'escalade', 'surf', 'vélo', 'golf', 'boxe', 'handball', 'pétanque', 'équitation', 'patinage', 'escrime', 'badminton', 'bowling', 'karaté'],
            ],
            'Instruments de musique' => [
                'author' => 'lea', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 60, 'favorites' => 0,
                'words' => ['guitare', 'piano', 'violon', 'batterie', 'trompette', 'flûte', 'harpe', 'accordéon', 'saxophone', 'tambour', 'xylophone', 'harmonica', 'violoncelle', 'triangle', 'contrebasse', 'clarinette', 'ukulélé', 'orgue'],
            ],
            'Objets de la maison' => [
                'author' => 'nathan', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 8, 'favorites' => 2,
                'words' => ['canapé', 'lampe', 'frigo', 'aspirateur', 'télévision', 'horloge', 'miroir', 'parapluie', 'brosse à dents', 'oreiller', 'fourchette', 'casserole', 'grille-pain', 'bougie', 'tapis', 'étagère', 'radiateur', 'balai', 'savon', 'serviette', 'cintre', 'robinet', 'baignoire', 'tiroir', 'escalier', 'fenêtre', 'clé', 'poubelle', 'théière', 'ventilateur'],
            ],
            'Moyens de transport' => [
                'author' => 'nathan', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 90, 'favorites' => 1,
                'words' => ['voiture', 'avion', 'train', 'bateau', 'vélo', 'moto', 'bus', 'métro', 'hélicoptère', 'fusée', 'trottinette', 'tracteur', 'camion', 'sous-marin', 'montgolfière', 'tramway', 'skateboard', 'taxi'],
            ],
            'Pays et monuments' => [
                'author' => 'nathan', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 15, 'favorites' => 4,
                'words' => ['tour Eiffel', 'pyramide', 'Big Ben', 'statue de la Liberté', 'Colisée', 'muraille de Chine', 'Taj Mahal', 'tour de Pise', 'arc de Triomphe', 'Stonehenge', 'Sphinx', 'Mont-Saint-Michel', 'Sagrada Família', 'Christ Rédempteur', 'Golden Gate', 'opéra de Sydney', 'Machu Picchu'],
            ],
            'Mes idées en vrac' => [
                'author' => 'nathan', 'visibility' => Visibility::Private, 'open' => false, 'days_ago' => 3, 'favorites' => 0,
                'words' => ['licorne', 'robot', 'château de sable', 'arc-en-ciel', 'volcan'],
            ],
            'Super-pouvoirs' => [
                'author' => 'ines', 'visibility' => Visibility::Public, 'open' => true, 'members_only' => true, 'days_ago' => 4, 'favorites' => 2,
                'words' => ['invisibilité', 'téléportation', 'voler', 'super force', 'lire dans les pensées', 'voyage dans le temps', 'respirer sous l\'eau', 'rétrécir', 'contrôler le feu', 'vision laser', 'super vitesse', 'parler aux animaux', 'traverser les murs', 'changer de forme'],
            ],
            'Contes et légendes' => [
                'author' => 'ines', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 25, 'favorites' => 5,
                'words' => ['dragon', 'sirène', 'licorne', 'sorcière', 'fée', 'ogre', 'chevalier', 'princesse', 'château', 'baguette magique', 'citrouille', 'pantoufle de verre', 'loup-garou', 'vampire', 'fantôme', 'troll', 'lutin', 'génie', 'tapis volant', 'potion', 'grimoire', 'couronne'],
                'contributions' => ['lea' => ['centaure', 'gargouille']],
            ],
            'Météo et nature' => [
                'author' => 'ines', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 50, 'favorites' => 1,
                'words' => ['soleil', 'nuage', 'pluie', 'orage', 'éclair', 'neige', 'arc-en-ciel', 'tornade', 'brouillard', 'grêle', 'montagne', 'cascade', 'volcan', 'désert', 'forêt', 'rivière', 'plage', 'île', 'grotte', 'lune', 'étoile'],
            ],
            'Expressions françaises' => [
                'author' => 'theo', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 7, 'favorites' => 3,
                'words' => ['coup de foudre', 'tomber dans les pommes', 'avoir le cafard', 'poser un lapin', 'coûter un bras', 'avoir un chat dans la gorge', 'mettre les pieds dans le plat', 'tirer les vers du nez', 'avoir la pêche', 'casser les pieds', 'en faire un fromage', 'raconter des salades', 'avoir la main verte', 'donner sa langue au chat'],
                'contributions' => ['ines' => ['avoir la tête dans les nuages', 'se faire rouler dans la farine']],
            ],
            'Jeux vidéo' => [
                'author' => 'theo', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 35, 'favorites' => 2,
                'words' => ['manette', 'console', 'joystick', 'pixel', 'boss', 'vie bonus', 'game over', 'sauvegarde', 'niveau', 'casque VR', 'borne d\'arcade', 'champignon', 'épée', 'trésor', 'checkpoint', 'meilleur score'],
                'contributions' => ['nathan' => ['manette sans fil', 'speedrun']],
            ],
            'Soirée entre amis' => [
                'author' => 'theo', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 6, 'favorites' => 0,
                'words' => ['karaoké', 'pizza', 'jeu de société', 'canapé', 'pop-corn', 'film d\'horreur', 'chips', 'guitare', 'jeu de cartes', 'blind test', 'limonade', 'loup-garou', 'fou rire', 'playlist'],
            ],
            'Hiver au Québec' => [
                'author' => 'chloe', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 9, 'favorites' => 2,
                'words' => ['tuque', 'mitaines', 'érable', 'sirop d\'érable', 'poutine', 'motoneige', 'patinoire', 'raquettes', 'bonhomme de neige', 'cabane à sucre', 'tempête', 'glaçon', 'traîneau', 'castor', 'orignal', 'hockey'],
            ],
        ];
    }

    protected function groupCollections(): array
    {
        return [
            'Partie en famille' => [
                'author' => 'camille', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 3, 'favorites' => 5,
                'groups' => ['Animaux de la ferme', 'Animaux sauvages', 'Fruits et légumes', 'Métiers', 'Moyens de transport'],
                'contributions' => ['lea' => ['Sports'], 'ines' => ['Contes et légendes']],
            ],
            'Spécial gourmands' => [
                'author' => 'hugo', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 10, 'favorites' => 2,
                'groups' => ['Fruits et légumes', 'Desserts', 'Plats du monde'],
            ],
            'Imaginaire' => [
                'author' => 'ines', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 18, 'favorites' => 3,
                'groups' => ['Contes et légendes', 'Super-pouvoirs', 'Jeux vidéo'],
                'contributions' => ['camille' => ['Animaux sauvages']],
            ],
            'Tour du monde' => [
                'author' => 'nathan', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 40, 'favorites' => 1,
                'groups' => ['Pays et monuments', 'Plats du monde', 'Moyens de transport', 'Météo et nature', 'Hiver au Québec'],
            ],
            'Grande soirée' => [
                'author' => 'theo', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 2, 'favorites' => 4,
                'groups' => ['Expressions françaises', 'Jeux vidéo', 'Sports', 'Instruments de musique', 'Objets de la maison', 'Métiers'],
                'contributions' => ['nathan' => ['Mes idées en vrac', 'Pays et monuments']],
            ],
            'Brouillons' => [
                'author' => 'nathan', 'visibility' => Visibility::Private, 'open' => false, 'days_ago' => 1, 'favorites' => 0,
                'groups' => ['Mes idées en vrac', 'Objets de la maison'],
            ],
        ];
    }
}
