<?php

declare(strict_types=1);

return [
    'site_name' => 'Gribouille',
    'description' => '独自或与朋友创建自定义词语列表，然后直接在 Gribouille 上实时玩你画我猜，或导出词语用于其他网站。',
    'explore' => [
        'title' => '探索',
        'description' => '浏览社区分享的词语列表，在 Gribouille 上游玩或导出用于你的游戏。',
    ],
    'draw' => [
        'title' => '自由绘画',
        'description' => '在 Gribouille 上练习绘画或自由试用各种绘画工具。',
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
