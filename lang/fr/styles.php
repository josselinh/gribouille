<?php

declare(strict_types=1);

return [
    'command' => [
        'style_column' => 'Style',
        'users_column' => 'Utilisateurs',
        'how_to_apply' => 'Pour donner un style à tous les utilisateurs, lancez : php artisan app:apply-style <style>',
        'unknown_style' => 'Style « :style » inconnu. Styles possibles : :styles.',
        'unchanged' => 'Tous les utilisateurs ont déjà le style :style.',
        'confirm' => '{1} Donner le style :style à l’utilisateur qui en a un autre ?|[2,*] Donner le style :style aux :count utilisateurs qui en ont un autre ?',
        'cancelled' => 'Rien n’a été modifié.',
        'applied' => '{1} Le style :style a été donné à 1 utilisateur.|[2,*] Le style :style a été donné à :count utilisateurs.',
    ],
];
