<?php

declare(strict_types=1);

return [
    'command' => [
        'style_column' => 'Style',
        'users_column' => 'Users',
        'how_to_apply' => 'To give a style to every user, run: php artisan app:apply-style <style>',
        'unknown_style' => 'Unknown style “:style”. Possible styles: :styles.',
        'unchanged' => 'Every user already has the style :style.',
        'confirm' => '{1} Give the style :style to the 1 user who has another one?|[2,*] Give the style :style to the :count users who have another one?',
        'cancelled' => 'Nothing was changed.',
        'applied' => '{1} The style :style was given to 1 user.|[2,*] The style :style was given to :count users.',
    ],
];
