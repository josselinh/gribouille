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
    'mail' => [
        'greeting' => ':name，你好：',
        'open' => '查看游戏',
        'outro' => '你可以在偏好设置中选择接收哪些邮件。',
        'link_published' => [
            'subject' => '“:name”上的游戏即将开始',
            'line' => '“:name”上 :date 的游戏的组织者已发布加入链接。',
            'action' => '加入游戏',
        ],
        'cancelled' => [
            'subject' => '“:name”上的游戏已取消',
            'line' => '“:name”上 :date 的游戏已被组织者取消。',
        ],
        'rescheduled' => [
            'subject' => '“:name”上的游戏已改期',
            'line' => '“:name”上 :date 的游戏已改至 :new_date。你没有报名新的游戏：如果时间合适，请重新报名。',
            'action' => '查看新的游戏',
        ],
        'suspended' => [
            'subject' => '“:name”上的游戏已暂停',
            'line' => '“:name”上 :date 的游戏已暂停：组织者已无法访问该列表，或该列表不再共享。访问恢复后游戏将继续。',
        ],
        'deleted' => [
            'subject' => '“:name”上的游戏已删除',
            'line' => '“:name”上 :date 的游戏已被删除。',
        ],
        'reminder' => [
            'day' => [
                'subject' => '明天：“:name”上的游戏',
                'line' => '提醒：“:name”上的游戏将于 :date 开始。',
            ],
            'hour' => [
                'subject' => '一小时内：“:name”上的游戏',
                'line' => '提醒：“:name”上的游戏将于 :date 开始，不到一小时。',
            ],
            'link' => '加入链接将在游戏开始前不久显示在其页面上。',
        ],
        'favorited' => [
            'subject' => ':user 收藏了你在“:name”上的游戏',
            'line' => ':user 正在关注你在“:name”上 :date 的游戏。',
        ],
        'digest' => [
            'subject' => '你在“:name”上的游戏有新玩家|你在“:name”上的游戏有 :count 名新玩家',
            'line' => ':players 报名了你在“:name”上 :date 的游戏。|:players 报名了你在“:name”上 :date 的游戏。',
            'seats' => '现已占用 :capacity 个名额中的 :taken 个。',
        ],
    ],
    'command' => [
        'reminders_sent' => '已发送 :count 条提醒。',
        'digests_sent' => '已汇总 :count 场游戏。',
    ],
];
