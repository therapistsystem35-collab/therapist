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
        'line' => 'حجز :patient موعداً يوم :date الساعة :time في :location. تحقّق من تقويمك.',
        'button' => 'افتح التقويم',
    ],
    'request' => [
        'subject' => 'يريد :patient حجز موعد يوم :date الساعة :time',
        'line' => 'يريد :patient حجز موعد يوم :date الساعة :time في :location. تواصل معه لتأكيد الموعد، ثم اقبل الطلب أو ارفضه.',
        'button' => 'راجع الطلب',
    ],
    'changed' => [
        'subject' => 'غيّر :patient الموعد إلى يوم :date الساعة :time',
        'line' => 'غيّر :patient الموعد إلى يوم :date الساعة :time في :location.',
        'button' => 'افتح التقويم',
    ],
    'cancelled' => [
        'subject' => 'ألغى :patient الموعد يوم :date الساعة :time',
        'line' => 'ألغى :patient الموعد يوم :date الساعة :time في :location.',
        'button' => 'افتح التقويم',
    ],
    'link_paused' => [
        'title' => 'رابط الحجز متوقف مؤقتاً',
        'line' => 'هناك :count طلب حجز أو أكثر بانتظار الرد، لذلك توقف استقبال طلبات المرضى الجدد مؤقتاً. ما زال المرضى السابقون يستطيعون الحجز. أجب عن بعضها من طلبات الحجز في صفحة المواعيد ويعود الرابط للعمل.',
    ],
    'request_cancelled' => [
        'subject' => 'ألغى :patient طلب الحجز ليوم :date الساعة :time',
        'line' => 'ألغى :patient طلب الحجز الذي أرسله ليوم :date الساعة :time.',
    ],
    'confirmation_failed' => [
        'subject' => 'لم يصل تأكيد حجز إلى المريض',
        'line' => 'لم نتمكن من إيصال التأكيد إلى :name. يرجى التواصل معه.',
    ],
    'expiring' => [
        'subject' => 'طلب حجز تنتهي مهلته قريباً',
        'line' => 'تنتهي مهلة طلب الحجز من :patient ليوم :date الساعة :time عند :expires. اقبله أو ارفضه قبل ذلك من طلبات الحجز في صفحة المواعيد.',
    ],
    'expired' => [
        'subject' => 'انتهت مهلة طلب حجز',
        'line' => 'انتهت مهلة طلب الحجز من :patient ليوم :date الساعة :time قبل الرد عليه. يرى المريض أن العيادة لم تتمكن من تأكيده.',
    ],
    'proposal_accepted' => [
        'subject' => 'أكّد :patient الموعد المقترح: :date الساعة :time',
        'line' => 'أكّد :patient الموعد الذي اقترحته: :date الساعة :time في :location. أصبح في تقويمك.',
        'button' => 'افتح التقويم',
    ],
    'proposal_declined' => [
        'subject' => 'رفض :patient الموعد المقترح',
        'line' => 'رفض :patient الموعد الذي اقترحته بدلاً من طلبه ليوم :date الساعة :time. أُغلق الطلب وأصبح الوقت متاحاً.',
    ],
    'proposal_expired' => [
        'subject' => 'انتهت مهلة الموعد المقترح',
        'line' => 'لم يرد :patient على الموعد الذي اقترحته بدلاً من طلبه ليوم :date الساعة :time. أُغلق الطلب وأصبح الوقت متاحاً.',
    ],
    'proposal_not_sent' => [
        'subject' => 'لم يعد الموعد الذي اقترحته على :patient متاحاً',
        'line' => 'حُجز الموعد الذي اقترحته على :patient (:date الساعة :time) قبل إرسال الرسالة، فلم يُرسل شيء. الطلب بانتظارك من جديد: اقبله أو ارفضه أو اقترح موعداً آخر.',
        'button' => 'راجع الطلب',
    ],
    'a_patient' => 'مريض',
    'the_patient' => 'المريض',
    'message_failed' => [
        'subject' => 'تعذّر إيصال رسالة حجز',
        'line' => 'تعذّر إيصال رسالة واتساب إلى :name بخصوص الحجز. يرجى التواصل معه.',
    ],
    'message_not_sent' => [
        'subject' => 'لم تُرسل رسالة إلى :patient: يرجى الاتصال',
        'line' => 'تعذّر إرسال رسالة واتساب إلى :patient (:date الساعة :time) في الوقت المناسب، فلم يُرسل شيء. يرجى الاتصال بالمريض.',
        'button' => 'فتح الطلب',
    ],
];
