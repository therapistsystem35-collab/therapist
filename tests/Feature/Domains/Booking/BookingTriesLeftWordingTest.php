<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
 * HUS-172: the code step says "1 try left" (singular) and "tries left" (plural), and a second code asked
 * within the resend wait says to wait, in English and Arabic.
 */

function triesSetUp(string $locale): string
{
    [, , $slug] = publicFlowSetUp(otp: true);
    test()->withCookie('tl_locale', $locale);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));

    return $slug;
}

function triesWrong(string $slug): string
{
    test()->post("/book/{$slug}/code", ['code' => '000000'])->assertRedirect();

    return (string) session('errors')?->first('code');
}

it('counts down "tries left" and says "1 try left" before the last try, in English', function (): void {
    $slug = triesSetUp('en');

    expect(triesWrong($slug))->toEndWith('4 tries left.')
        ->and(triesWrong($slug))->toEndWith('3 tries left.')
        ->and(triesWrong($slug))->toEndWith('2 tries left.')
        ->and(triesWrong($slug))->toBe('That code is not right. Please check the WhatsApp message and type it again. 1 try left.');
});

it('counts down the tries in Arabic, with no English left in the sentence', function (): void {
    $slug = triesSetUp('ar');

    expect(triesWrong($slug))->toContain('المحاولات المتبقية: 4')
        ->and(triesWrong($slug))->toContain('المحاولات المتبقية: 3')
        ->and(triesWrong($slug))->toContain('المحاولات المتبقية: 2');

    $last = triesWrong($slug);
    expect($last)->toBe('الرمز غير صحيح. يرجى التأكد من رسالة واتساب وإدخاله مجدداً. المحاولات المتبقية: 1.')
        ->and($last)->not->toMatch('/[A-Za-z]/');
});

it('says to wait when a second code is asked within the resend wait, with the seconds, in English and Arabic', function (string $locale, string $wait, string $oneSecond): void {
    $slug = triesSetUp($locale);

    publicFlowNewDetails($slug)->assertRedirect();
    expect((string) session('errors')?->first('phone'))->toBe($wait);

    test()->travel(59)->seconds();
    publicFlowNewDetails($slug)->assertRedirect();
    expect((string) session('errors')?->first('phone'))->toBe($oneSecond);

    expect(Queue::pushed(SendBookingOtpJob::class))->toHaveCount(1);
})->with([
    'en' => ['en', 'A code was just sent. Please wait 60 seconds before asking for another.', 'A code was just sent. Please wait 1 second before asking for another.'],
    'ar' => ['ar', 'أُرسل رمز للتو. يمكنك طلب رمز آخر بعد (60) ثانية.', 'أُرسل رمز للتو. يمكنك طلب رمز آخر بعد (1) ثانية.'],
]);
