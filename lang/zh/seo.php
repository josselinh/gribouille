<?php

declare(strict_types=1);

return [
    'site_name' => 'Gribouille',
    'description' => '独自或与他人一起为 Skribbl.io 创建自定义词语列表，然后将它们组合成一场游戏，并把词语复制到你的 Skribbl.io 房间。',
    'explore' => [
        'title' => '探索',
        'description' => '浏览社区分享的词语列表，并导出用于你的 Skribbl.io 游戏。',
    ],
    'privacy' => [
        'title' => '隐私政策',
        'description' => 'Gribouille 会保存你的哪些数据、原因以及如何删除。',
    ],
    'word_group' => [
        'description' => '可导出到 Skribbl.io 的 :count 个词语：:words',
    ],
    'group_collection' => [
        'description' => '适用于 Skribbl.io 的 :count 个词语组合集：:groups',
    ],
    'game' => [
        'title' => [
            'gribouille' => 'Gribouille 游戏：:name',
            'skribbl' => 'Skribbl.io 游戏：:name',
            'other' => '绘画游戏：:name',
        ],
        'description' => [
            'gribouille' => 'Gribouille 游戏“:name”，时间为 :date。报名即可在其房间中游玩。',
            'skribbl' => 'Skribbl.io 游戏“:name”，时间为 :date。报名即可在游戏开放时获得链接。',
            'other' => '绘画游戏“:name”，时间为 :date。报名即可在游戏开放时获得链接。',
        ],
    ],
];
