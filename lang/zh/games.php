<?php

declare(strict_types=1);

return [
    'not_allowed_on_private_item' => '无法在只有创建者可见的项目上安排游戏。请先将其公开或开放贡献。',
    'already_registered' => '你已报名参加这场游戏。',
    'not_registered' => '你没有报名参加这场游戏。',
    'registrations_closed' => '这场游戏的报名已结束。',
    'full' => '这场游戏已满员。',
    'not_active' => '这场游戏已结束或已取消。',
    'organizer_stays' => '游戏的组织者不能退出游戏，请改为取消游戏。',
    'organizer_only' => '只有游戏的组织者可以这样做。',
    'link_not_yet' => '链接可以在游戏开始前 :minutes 分钟至游戏结束期间发布。',
    'validation' => [
        'in_the_past' => '游戏的开始时间必须在未来。',
        'too_far' => '游戏最多只能提前 :months 个月安排。',
        'too_many' => '你已经在组织 :max 场即将进行的游戏。请等待其中一场结束，或取消一场。',
        'skribbl_url' => '请粘贴你的 Skribbl.io 房间链接，例如 https://skribbl.io/?AbCd1234。',
    ],
    'calendar' => [
        'title' => 'Skribbl.io 游戏：:name',
        'description' => '游戏链接将在游戏开始前不久显示在其页面上：:url',
    ],
];
