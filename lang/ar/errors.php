<?php

/**
 * HTTP error and maintenance pages (resources/js/site/pages/ErrorPage.tsx). Track D of
 * 8-react-only-frontend-plan.md; was resources/views/errors/*.blade.php.
 */
return [
    'page_title' => ':code - :heading | :app',

    'pages' => [
        'bad_request' => [
            'heading' => 'طلب غير صالح',
            'message' => 'تعذّر فهم الطلب. تحقّق من العنوان أو النموذج وحاول مرة أخرى.',
        ],
        'method_not_allowed' => [
            'heading' => 'طريقة غير مسموح بها',
            'message' => 'لا يمكن فتح هذه الصفحة بهذه الطريقة. ارجع واستخدم روابط التطبيق وأزراره.',
        ],
        'gone' => [
            'heading' => 'الصفحة لم تعد موجودة',
            'message' => 'أُزيلت هذه الصفحة ولم تعد متاحة.',
        ],
        'payload_too_large' => [
            'heading' => 'الملف كبير جداً',
            'message' => 'الملف أو النموذج الذي أرسلته كبير جداً. الحد الأقصى للملفات 20 ميغابايت.',
        ],
        'unauthorized' => [
            'heading' => 'غير مصرّح',
            'message' => 'يجب تسجيل الدخول للوصول إلى هذه الصفحة.',
        ],
        'payment_required' => [
            'heading' => 'الدفع مطلوب',
            'message' => 'يتطلّب الوصول إلى هذه الصفحة دفعاً أو اشتراكاً.',
        ],
        'forbidden' => [
            'heading' => 'الوصول مرفوض',
            'message' => 'ليست لديك صلاحية الوصول إلى هذه الصفحة.',
        ],
        'not_found' => [
            'heading' => 'الصفحة غير موجودة',
            'message' => 'الصفحة التي تبحث عنها غير موجودة أو تم نقلها.',
        ],
        'page_expired' => [
            'heading' => 'انتهت صلاحية الصفحة',
            'message' => 'انتهت صلاحية رمز الأمان لهذه الصفحة. حدّث الصفحة للمتابعة، فغالباً ما زلت مسجّل الدخول.',
        ],
        'too_many_requests' => [
            'heading' => 'طلبات كثيرة جداً',
            'message' => 'أرسلت طلبات كثيرة. يُرجى الانتظار قليلاً قبل المحاولة مجدداً.',
        ],
        'server_error' => [
            'heading' => 'خطأ في الخادم',
            'message' => 'حدث خطأ من جهتنا ونعمل على إصلاحه. يُرجى المحاولة لاحقاً.',
        ],
        'bad_gateway' => [
            'heading' => 'الخادم لا يستجيب',
            'message' => 'الخادم لا يستجيب حالياً. يُرجى المحاولة مجدداً بعد قليل.',
        ],
        'service_unavailable' => [
            'heading' => 'الخدمة غير متاحة',
            'message' => 'نجري أعمال صيانة مؤقتة وسنعود قريباً.',
        ],
    ],

    'actions' => [
        'go_to_login' => 'الذهاب إلى تسجيل الدخول',
        'back_to_login' => 'العودة إلى تسجيل الدخول',
        'return_to_login' => 'العودة إلى تسجيل الدخول',
        'go_to_dashboard' => 'الذهاب إلى لوحة التحكم',
        'sign_out' => 'تسجيل الخروج',
        'refresh' => 'تحديث الصفحة',
        'wait_and_retry' => 'الانتظار وإعادة المحاولة',
        'try_again' => 'إعادة المحاولة',
    ],
];
