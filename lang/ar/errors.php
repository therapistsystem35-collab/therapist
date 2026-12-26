<?php

/**
 * HTTP error and maintenance pages (resources/js/site/pages/ErrorPage.tsx).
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

    /*
    | The 404 page (resources/js/site/errors/notFound). Production's 404 is English even on /ar/ URLs, so lang/ar holds the
    | same text on purpose and the rendered page is identical in both languages.
    */
    'not_found' => [
        'title' => '404 - Page Not Found | :app',
        'logo_alt' => 'TheraLink',
        'code' => 'Error 404',
        'heading' => 'This page pulled a muscle.',
        'message' => "The page you are looking for does not exist or has moved. Let's get you back on track.",
        'back_to_home' => 'Back to home',
        'back_to_dashboard' => 'Back to dashboard',
        'go_back' => 'Go back',
        'spine_title' => 'Side view of a human spine with its natural S curve: neck, upper back, lower back, sacrum and tailbone',
        'game_help' => 'Rotate and drag the :count loose :noun back into place.',
        'game_bone' => 'bone',
        'game_bones' => 'bones',
        'game_tip' => 'Tap a bone to turn it. It only fits upright, in its own gap.',
        'game_keys' => 'Keys: R or Space turns, arrows move (Shift for bigger steps), Enter drops, Esc returns it to the tray.',
        'shuffle' => 'Shuffle again',
        'stretch_toggle' => 'Try a :seconds second neck stretch',
        'stretch_title' => 'Neck stretch',
        'seconds' => 'seconds',
        'done' => 'All done. Your neck thanks you.',
        'restart' => 'Start again',
        'steps' => [
            'tilt_right' => ['name' => 'Tilt right', 'text' => 'Slowly tilt your right ear toward your right shoulder.'],
            'tilt_left' => ['name' => 'Tilt left', 'text' => 'Come back to center, then tilt your left ear toward your left shoulder.'],
            'chin' => ['name' => 'Chin to chest', 'text' => 'Gently lower your chin toward your chest and breathe out.'],
            'roll' => ['name' => 'Neck roll', 'text' => 'Lift your head and roll it in a slow, gentle circle.'],
        ],
    ],
];
