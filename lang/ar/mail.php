<?php

// React Email templates (resources/js/mail). The booking emails read booking_mail.php.
return [
    // The account emails (password reset code, account locked).
    'auth' => [
        'brand' => 'TheraLink',
        'greeting' => 'مرحباً،',
        'sign_off' => '— فريق TheraLink',
        'copyright' => '© :year TheraLink. جميع الحقوق محفوظة.',
    ],
    'reset_code' => [
        'subject' => 'رمز التحقق من TheraLink',
        'code' => 'رمز إعادة تعيين كلمة المرور في TheraLink هو:',
        'expires' => 'تنتهي صلاحية هذا الرمز خلال 10 دقائق. لا تشاركه مع أي أحد.',
        'ignore' => 'إذا لم تطلب ذلك، تجاهل هذه الرسالة.',
    ],
    'account_locked' => [
        'subject' => 'تم قفل حسابك في TheraLink مؤقتاً',
        'attempts' => 'لاحظنا محاولات دخول فاشلة متكررة إلى حسابك في TheraLink.',
        'locked' => 'لحمايتك، تم قفل تسجيل الدخول مؤقتاً.',
        'advice' => 'إذا كنت أنت من حاول، انتظر بضع دقائق ثم حاول مجدداً. وإن لم تكن أنت، تواصل مع المسؤول.',
    ],
    'case_report' => [
        'subject' => 'تقرير حالتك من TheraLink',
        'title' => 'تقرير حالتك من TheraLink',
        'greeting' => 'مرحباً :name،',
        'attached' => 'تقرير الحالة الخاص بـ :patient مرفق بصيغة PDF.',
        'private' => 'يرجى الحفاظ على خصوصية هذا المستند الطبي وحفظه في مكان آمن.',
        'sign_off' => 'TheraLink',
    ],
    'neglected_report' => [
        'subject' => 'تقرير الحالات المهملة من TheraLink — :month',
        'title' => 'تقرير الحالات المهملة الشهري',
        'greeting' => 'مرحباً :name،',
        'attached' => 'مرفق تقرير الحالات المهملة من TheraLink لشهر :month.',
        'contains' => '{0} لا يحتوي على حالات بلا جلسات منذ أكثر من 30 يوماً.|{1} يحتوي على حالة واحدة بلا جلسات منذ أكثر من 30 يوماً، بما فيها الحالات المفتوحة التي لم تُعقد لها أي جلسة.|{2} يحتوي على حالتين بلا جلسات منذ أكثر من 30 يوماً، بما فيها الحالات المفتوحة التي لم تُعقد لها أي جلسة.|[3,10] يحتوي على :count حالات بلا جلسات منذ أكثر من 30 يوماً، بما فيها الحالات المفتوحة التي لم تُعقد لها أي جلسة.|[11,*] يحتوي على :count حالة بلا جلسات منذ أكثر من 30 يوماً، بما فيها الحالات المفتوحة التي لم تُعقد لها أي جلسة.',
        'confidential' => 'يرجى التعامل مع المرفق على أنه معلومات سرية خاصة بالمرضى.',
    ],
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
