<?php

declare(strict_types=1);

return [
    'close' => 'Close',
    'open_full_view' => 'Open full view',
    'not_in_graph' => 'This node is not in the graph yet. Rebuild the graph or check the id.',

    'explorers' => [
        'entity-map' => [
            'admin' => ['label' => 'Entity relationship map', 'title' => 'Entity · Attribute relationship map'],
            'client' => ['label' => 'Shared entity report', 'title' => 'Shared entity report'],
        ],
        'referral-explorer' => [
            'admin' => ['label' => 'Referral network explorer', 'title' => 'Referral network explorer'],
            'client' => ['label' => 'Referral report', 'title' => 'Referral report'],
        ],
        'follow-explorer' => [
            'admin' => ['label' => 'Following network explorer', 'title' => 'Following network explorer'],
            'client' => ['label' => 'Following report', 'title' => 'Following report'],
        ],
        'shared-explorer' => [
            'admin' => ['label' => 'Co-play network explorer', 'title' => 'Co-play network explorer'],
            'client' => ['label' => 'Co-play report', 'title' => 'Co-play report'],
        ],
    ],

    'related_graph' => [
        'label' => 'Related graph',
        'heading' => 'Related graph: :id',
    ],

    'quick_look' => [
        'label' => 'Quick look',
        'heading' => 'Quick look: :id',
        'widget_heading' => 'Quick look · :graph',
        'search' => 'Find by id (starts with)…',
        'search_label' => 'Find a node by id',
        'empty' => 'No nodes yet. Rebuild the graph first.',
        'more' => 'and :count more in the full view.',
        'yes' => 'Yes',
        'no' => 'No',
        'relations' => [
            'parent' => 'Referred by',
            'child' => 'Referred',
            'follows' => 'Follows',
            'follower' => 'Followed by',
            'partner' => 'Shares with',
        ],
        'stats' => [
            'depth' => 'Depth',
            'direct_referrals' => 'Direct referrals',
            'total_downstream' => 'Total downstream',
            'in_a_cycle' => 'In a cycle',
            'self_referral' => 'Self-referral',
            'followers' => 'Followers',
            'following' => 'Following',
            'mutual' => 'Mutual',
            'partners' => 'Partners',
            'repeat_partners' => 'Repeat partners',
            'things_shared' => 'Things shared',
        ],
    ],

    'activity' => [
        'per_year' => ':title per year',
        'empty' => 'Nothing in the last :years years.',
        'item' => 'Item',
        'total' => 'Total',
        'all' => 'All',
    ],
];
