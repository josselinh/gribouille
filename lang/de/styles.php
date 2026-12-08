<?php

declare(strict_types=1);

return [
    'command' => [
        'style_column' => 'Stil',
        'users_column' => 'Benutzer',
        'how_to_apply' => 'Um allen Benutzern einen Stil zu geben, führen Sie aus: php artisan app:apply-style <style>',
        'unknown_style' => 'Unbekannter Stil „:style“. Mögliche Stile: :styles.',
        'unchanged' => 'Alle Benutzer haben bereits den Stil :style.',
        'confirm' => '{1} Dem 1 Benutzer mit einem anderen Stil den Stil :style geben?|[2,*] Den :count Benutzern mit einem anderen Stil den Stil :style geben?',
        'cancelled' => 'Es wurde nichts geändert.',
        'applied' => '{1} Der Stil :style wurde 1 Benutzer gegeben.|[2,*] Der Stil :style wurde :count Benutzern gegeben.',
    ],
];
