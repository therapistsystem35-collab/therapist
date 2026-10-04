<?php

return [
    'greeting' => 'مرحباً :name،',
    'minutes' => ':count دقيقة',
    'detail_when' => 'الموعد',
    'detail_duration' => 'المدة',
    'detail_location' => 'المكان',
    'detail_patient' => 'المريض',
    'new' => 'مريض جديد',
    'returning' => 'مريض سابق',
    'confirmed' => [
        'subject' => 'حجز :patient موعداً يوم :date الساعة :time',
        'line' => 'حجز :patient موعداً يوم :date الساعة :time في :location. الموعد في تقويمك.',
        'button' => 'افتح التقويم',
    ],
    'request' => [
        'subject' => 'يريد :patient حجز موعد يوم :date الساعة :time',
        'line' => 'يريد :patient حجز موعد يوم :date الساعة :time في :location. تواصل معه لتأكيد الموعد، ثم اقبل الطلب أو ارفضه.',
        'button' => 'راجع الطلب',
    ],
    'cancelled' => [
        'subject' => 'ألغى :patient الموعد يوم :date الساعة :time',
        'line' => 'ألغى :patient الموعد يوم :date الساعة :time في :location.',
        'button' => 'افتح التقويم',
    ],
];
