<?php

declare(strict_types=1);

return [
    'already_registered' => '你已报名参加这场游戏。',
    'not_registered' => '你没有报名参加这场游戏。',
    'registrations_closed' => '这场游戏的报名已结束。',
    'full' => '这场游戏已满员。',
    'not_active' => '这场游戏已结束或已取消。',
    'started' => '游戏已经开始：日期、地点和规则不再更改。',
    'not_started' => '游戏尚未开始：请改为取消它。',
    'organizer_stays' => '游戏的组织者不能退出游戏，请改为取消游戏。',
    'organizer_only' => '只有游戏的组织者可以这样做。',
    'share_public' => '公开游戏不需要分享链接：所有人都能看到它。',
    'link_not_yet' => '链接可以在游戏开始前 :minutes 分钟至游戏结束期间发布。',
    'play' => [
        'not_open' => '这场游戏的房间尚未开放。',
        'anonymous_player' => '玩家 :number',
        'cannot_launch' => '房间里有两名玩家后游戏即可开始。',
        'cannot_pause' => '游戏只能在进行中暂停。',
        'not_paused' => '游戏没有暂停。',
        'no_words' => '这场游戏的词组中没有可画的词。',
        'not_choosing' => '这个词已无法选择。',
        'drawing_refused' => '这幅画已无法发送。',
        'excluded' => '你已被移出此游戏的房间。',
        'cannot_exclude' => '无法再将此玩家移出。',
        'excluded_spectator' => '你已被移出此游戏的观众。',
        'read_only_spectator' => '你正在以只读方式观看此房间：无法发表评论。',
        'cannot_exclude_spectator' => '无法再将此观众移出。',
        'cannot_report' => '无法再举报此画作。',
    ],
    'validation' => [
        'period_too_long' => '时间段不能超过 :days 天。',
        'in_the_past' => '游戏的开始时间必须在未来。',
        'ends_in_past' => '游戏将已经结束：请选择更长的时长。',
        'too_far' => '游戏最多只能提前 :months 个月安排。',
        'too_many' => '你已经在组织 :max 场即将进行的游戏。请等待其中一场结束，或取消一场。',
        'fewer_seats_than_players' => '已有 :min 名玩家报名：游戏的名额不能少于这个数。',
        'skribbl_url' => '请粘贴你的 Skribbl.io 房间链接，例如 https://skribbl.io/?AbCd1234。',
        'room_url' => '请粘贴房间的完整地址，以 https:// 开头。',
        'word_group_not_found' => '其中一个词组不存在，或你无法查看它。',
        'word_group_wrong_language' => '词组“:name”的语言是:group_language，而游戏的语言是:language。',
    ],
    'generated_title' => [
        'title' => ':when：:groups',
        'moments' => [
            'morning' => '上午',
            'noon' => '午间',
            'afternoon' => '下午',
            'evening' => '晚上',
            'night' => '深夜',
        ],
        'two' => ':first和:second',
        'two_and_others' => ':first、:second等 :n 个',
        'one_and_others' => ':first等 :n 个',
    ],
    'calendar' => [
        'title' => [
            'gribouille' => 'Gribouille 游戏：:name',
            'skribbl' => 'Skribbl.io 游戏：:name',
            'other' => '绘画游戏：:name',
        ],
        'description' => [
            'gribouille' => '游戏房间将在开始前不久在其页面上开放：:url',
            'skribbl' => '游戏链接将在游戏开始前不久显示在其页面上：:url',
            'other' => '游戏链接将在游戏开始前不久显示在其页面上：:url',
        ],
    ],
    'mail' => [
        'greeting' => ':name，你好：',
        'open' => '查看游戏',
        'outro' => '你可以在邮件设置中选择接收哪些邮件。',
        'link_published' => [
            'subject' => '游戏“:name”即将开始',
            'line' => ':date 的游戏“:name”的组织者已发布加入链接。',
            'action' => '加入游戏',
        ],
        'link_missing' => [
            'subject' => '请发布你的游戏“:name”的链接',
            'line' => '你 :date 的游戏“:name”将在一小时后开始，但链接尚未发布：请在游戏管理页面上发布它，以便玩家加入。',
            'action' => '发布链接',
        ],
        'room_opened' => [
            'subject' => '游戏“:name”的房间已开放',
            'line' => ':date 的游戏“:name”的房间已开放：进入房间即可开始游戏。',
            'action' => '进入房间',
        ],
        'overtime' => [
            'subject' => '你的游戏“:name”已超过预计结束时间',
            'line' => ':date 的游戏“:name”预计在 :time 结束。游戏结束后，请在其页面上结束它：在此之前它会一直进行，最多持续到预计结束后 :hours 小时。',
        ],
        'full' => [
            'subject' => '你的游戏“:name”已满员',
            'line' => '你 :date 的游戏“:name”的 :capacity 个名额已全部被占用。',
        ],
        'cancelled' => [
            'subject' => '游戏“:name”已取消',
            'line' => ':date 的游戏“:name”已被组织者取消。',
        ],
        'rescheduled' => [
            'subject' => '游戏“:name”已改期',
            'line' => ':date 的游戏“:name”已改至 :new_date。你没有报名新的游戏：如果时间合适，请重新报名。',
            'action' => '查看新的游戏',
        ],
        'deleted' => [
            'subject' => '游戏“:name”已删除',
            'line' => ':date 的游戏“:name”已被删除。',
        ],
        'reminder' => [
            'day' => [
                'subject' => '明天：游戏“:name”',
                'line' => '提醒：游戏“:name”将于 :date 开始。',
            ],
            'hour' => [
                'subject' => '一小时内：游戏“:name”',
                'line' => '提醒：游戏“:name”将于 :date 开始，不到一小时。',
            ],
            'link' => '加入链接将在游戏开始前不久显示在其页面上。',
        ],
        'digest' => [
            'subject' => '你的游戏“:name”有新玩家|你的游戏“:name”有 :count 名新玩家',
            'line' => ':players 报名了你 :date 的游戏“:name”。|:players 报名了你 :date 的游戏“:name”。',
            'seats' => '现已占用 :capacity 个名额中的 :taken 个。',
            'subject_changes' => '你的游戏“:name”的玩家有变动',
            'left' => ':left 退出了你的游戏。|:left 退出了你的游戏。',
        ],
        'alert_matched' => [
            'subject' => '符合你提醒的新游戏：“:name”',
            'line' => '一场将于 :date 开始的新游戏“:name”符合你保存的提醒。',
        ],
    ],
    'alerts' => [
        'channel_required' => '请至少选择一种通知方式（应用内通知或电子邮件）。',
        'limit_reached' => '你最多可以保存 :max 个游戏提醒。',
        'upcoming_only' => '只能为即将开始的游戏创建提醒。',
    ],
    'command' => [
        'reminders_sent' => '已发送 :count 条提醒。',
        'digests_sent' => '已汇总 :count 场游戏。',
        'overtime_notices_sent' => '已通知 :count 位组织者。',
    ],
];
