<?php

// React Email templates (resources/js/mail). The booking emails read booking_mail.php.
return [
    'contact_submission' => [
        'subject' => 'رسالة تواصل جديدة من موقع TheraLink',
        'title' => 'رسالة تواصل جديدة من الموقع',
        'name' => 'الاسم',
        'email' => 'البريد الإلكتروني',
        'message' => 'الرسالة',
    ],
    'contact_received' => [
        'subject' => '[تواصل TheraLink] :type — :subject',
        'title' => 'استفسار تواصل TheraLink',
        'warning' => 'وصلت هذه الرسالة من نموذج التواصل العام في TheraLink. تعامل مع الروابط وبيانات التواصل على أنها معلومات من زائر لم يتم التحقق منها.',
        'submitted' => 'تاريخ الإرسال',
        'name' => 'الاسم',
        'email' => 'البريد الإلكتروني',
        'phone' => 'الهاتف',
        'phone_missing' => 'غير مذكور',
        'enquiry_type' => 'نوع الاستفسار',
        'subject_label' => 'الموضوع',
        'message' => 'الرسالة',
    ],
];
