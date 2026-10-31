<?php

// The Cloudflare Turnstile bot check (components/turnstile-scripts, booking/partials/turnstile).
return [
    // On the submit button until the check is done (booking pages).
    'checking' => 'جارٍ التحقق…',
    'checking_status' => 'نتحقق من أنك شخص حقيقي…',
    // Said once when the button is pressed before the check is done: nothing to do, it sends by itself.
    'held' => 'لحظة من فضلك. سنرسل بياناتك تلقائياً فور انتهاء التحقق.',
    'interactive' => 'يرجى إكمال التحقق أعلاه للمتابعة.',
    'expired' => 'انتهت مدة التحقق. نتحقق من جديد…',
    'failed' => 'تعذّر التحقق من أنك شخص حقيقي. اضغط حاول مجدداً. إذا تكرر ذلك، تأكد من اتصالك بالإنترنت وأعد تحميل الصفحة.',
    'try_again' => 'حاول مجدداً',
];
