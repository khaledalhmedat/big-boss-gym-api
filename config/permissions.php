<?php

/*
| Capabilities returned in user.permissions[] so the Flutter app can show the
| right screens. They are hints for the UI only: every endpoint is protected
| server-side by role middleware and Policies.
*/

$coach = [
    'players.view', 'players.manage', 'activation_codes.manage',
    'subscriptions.view',
    'attendance.manage',
    'appointments.manage',
    'tasks.manage',
    'measurements.manage',
    'training.manage',
    'nutrition.manage',
    'program_requests.handle',
    'store.browse',
];

return [
    'roles' => [
        'customer' => [
            'store.browse', 'orders.own', 'addresses.own',
        ],

        'player' => [
            'me.home', 'me.subscription', 'me.attendance', 'me.measurements', 'me.training',
            'me.nutrition', 'me.appointments', 'program_requests.create',
            'store.browse', 'orders.own', 'addresses.own',
        ],

        'coach' => $coach,

        'admin' => array_values(array_unique(array_merge($coach, [
            'coaches.manage',
            'players.status',
            'plans.manage', 'subscriptions.manage', 'payments.manage',
            'notifications.broadcast',
            'orders.manage',
            'shop.manage',
            'reports.view',
        ]))),
    ],
];
