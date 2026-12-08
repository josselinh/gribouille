<?php

declare(strict_types=1);

return [
    'command' => [
        'style_column' => '风格',
        'users_column' => '用户数',
        'how_to_apply' => '要为所有用户设置一种风格，请运行：php artisan app:apply-style <style>',
        'unknown_style' => '未知风格“:style”。可用风格：:styles。',
        'unchanged' => '所有用户都已经是 :style 风格。',
        'confirm' => '{1} 要将 :style 风格应用到使用其他风格的 1 位用户吗？|[2,*] 要将 :style 风格应用到使用其他风格的 :count 位用户吗？',
        'cancelled' => '没有做任何更改。',
        'applied' => '{1} 已为 1 位用户设置 :style 风格。|[2,*] 已为 :count 位用户设置 :style 风格。',
    ],
];
