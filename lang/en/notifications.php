<?php

// Titles and bodies of the notifications the server sends (F12).
return [
    'appointment_created_title' => 'New appointment',
    'appointment_created_body' => 'You have a :type appointment on :date at :time with :trainer.',
    'appointment_updated_title' => 'Appointment changed',
    'appointment_updated_body' => 'Your :type appointment is now on :date at :time with :trainer.',
    'appointment_cancelled_title' => 'Appointment cancelled',
    'appointment_cancelled_body' => 'Your appointment on :date at :time was cancelled.',
    'training_assigned_title' => 'New training program',
    'training_assigned_body' => 'You have been assigned ":program".',
    'nutrition_assigned_title' => 'New nutrition plan',
    'nutrition_assigned_body' => 'You have been assigned ":plan".',
    'program_request_created_title' => 'New program request',
    'program_request_created_body' => ':player asks for a :type program.',
    'program_request_rejected_title' => 'Request rejected',
    'program_request_rejected_body' => 'Your :type program request was rejected. Reason: :reason',
    'subscription_expiring_title' => 'Subscription reminder',
    'subscription_expiring_7_days' => 'Your subscription ends in 7 days, on :date.',
    'subscription_expiring_3_days' => 'Your subscription ends in 3 days, on :date.',
    'subscription_expiring_last_day' => 'Today is the last day of your subscription.',
    'subscription_expiring_ended' => 'Your subscription ended yesterday. Renew it to keep training.',
    'appointment_types' => [
        'personal_training' => 'personal training',
        'assessment' => 'assessment',
        'follow_up' => 'follow-up',
    ],
    'request_types' => [
        'training' => 'training',
        'nutrition' => 'nutrition',
    ],
];
