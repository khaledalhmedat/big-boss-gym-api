<?php

return [
    'validation_failed' => 'البيانات المدخلة غير صحيحة.',
    'unauthenticated' => 'يجب تسجيل الدخول.',
    'forbidden' => 'ليس لديك صلاحية لتنفيذ هذا الإجراء.',
    'not_found' => 'العنصر المطلوب غير موجود.',
    'method_not_allowed' => 'طريقة الطلب غير مسموحة.',
    'too_many_requests' => 'طلبات كثيرة جدًا، حاول لاحقًا.',
    'server_error' => 'حدث خطأ ما، حاول لاحقًا.',

    'idempotency_key_required' => 'الترويسة Idempotency-Key مطلوبة لهذا الطلب.',
    'idempotency_key_reused' => 'مفتاح Idempotency-Key مستخدم سابقًا لطلب مختلف.',
    'idempotency_request_in_progress' => 'طلب بنفس مفتاح Idempotency-Key ما زال قيد المعالجة.',

    'invalid_credentials' => 'رقم الهاتف أو كلمة السر غير صحيحة.',
    'account_locked' => 'محاولات خاطئة كثيرة، الحساب موقوف مؤقتًا. حاول لاحقًا.',
    'account_disabled' => 'هذا الحساب موقوف.',
    'phone_taken' => 'رقم الهاتف مسجل مسبقًا.',
    'invalid_current_password' => 'كلمة السر الحالية غير صحيحة.',
    'invalid_activation_code' => 'رمز التفعيل غير صحيح.',
    'activation_code_expired' => 'انتهت صلاحية رمز التفعيل. اطلب رمزًا جديدًا من النادي.',
    'activation_locked' => 'محاولات خاطئة كثيرة، التفعيل مقفل لمدة 15 دقيقة.',
    'activation_not_allowed' => 'الحساب مفعّل أو موقوف، ولا يحتاج رمز تفعيل.',
    'invalid_program_request' => 'الطلب غير صالح: يجب أن يكون طلبًا معلّقًا لهذا اللاعب ومن النوع نفسه.',
    'day_not_in_program' => 'يوم التمرين لا يتبع هذا البرنامج.',
    'exercise_not_in_session' => 'هذا التمرين ليس ضمن تمارين الجلسة.',
    'already_pending_request' => 'لديك طلب من النوع نفسه قيد المراجعة.',
    'conflict' => 'لا يمكن تنفيذ هذا الإجراء في الحالة الحالية.',

    'already_checked_in' => 'تم تسجيل حضور اللاعب اليوم مسبقًا.',
    'insufficient_stock' => 'الكمية المتوفرة غير كافية.',
    'over_receipt' => 'الكمية المستلمة تتجاوز الكمية المتبقية.',
    'over_payment' => 'المبلغ المدفوع يتجاوز الرصيد المتبقي.',
    'duplicate_sku' => 'رمز SKU موجود مسبقًا.',
    'stocktake_already_open' => 'توجد جلسة جرد مفتوحة بالفعل.',
    'reason_required' => 'السبب مطلوب.',
    'document_voided' => 'هذا المستند ملغى.',
];
