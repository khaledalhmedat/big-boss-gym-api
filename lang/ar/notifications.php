<?php

// Titles and bodies of the notifications the server sends (F12).
return [
    'appointment_created_title' => 'موعد جديد',
    'appointment_created_body' => 'لديك موعد :type يوم :date الساعة :time مع :trainer.',
    'appointment_updated_title' => 'تعديل موعد',
    'appointment_updated_body' => 'أصبح موعدك :type يوم :date الساعة :time مع :trainer.',
    'appointment_cancelled_title' => 'إلغاء موعد',
    'appointment_cancelled_body' => 'أُلغي موعدك يوم :date الساعة :time.',
    'training_assigned_title' => 'برنامج تدريبي جديد',
    'training_assigned_body' => 'أُسند لك برنامج «:program».',
    'nutrition_assigned_title' => 'خطة غذائية جديدة',
    'nutrition_assigned_body' => 'أُسندت لك خطة «:plan».',
    'program_request_created_title' => 'طلب برنامج جديد',
    'program_request_created_body' => ':player يطلب برنامج :type.',
    'program_request_rejected_title' => 'رُفض طلبك',
    'program_request_rejected_body' => 'رُفض طلب برنامج :type. السبب: :reason',
    'subscription_expiring_title' => 'تذكير بالاشتراك',
    'subscription_expiring_7_days' => 'ينتهي اشتراكك بعد 7 أيام، في :date.',
    'subscription_expiring_3_days' => 'ينتهي اشتراكك بعد 3 أيام، في :date.',
    'subscription_expiring_last_day' => 'اليوم آخر يوم في اشتراكك.',
    'subscription_expiring_ended' => 'انتهى اشتراكك أمس. جدّده لتتابع تدريبك.',
    'appointment_types' => [
        'personal_training' => 'تدريب شخصي',
        'assessment' => 'تقييم',
        'follow_up' => 'متابعة',
    ],
    'request_types' => [
        'training' => 'تدريب',
        'nutrition' => 'تغذية',
    ],
];
