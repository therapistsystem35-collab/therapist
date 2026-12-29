<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Mail\SubscriptionReceiptMail;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\SubscriptionMoneyCheck;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Users\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
    ]);
    $this->travelTo('2026-12-13 12:00:00');
});

// The seven money rules hold after every scenario.
afterEach(function (): void {
    expect(array_filter(app(SubscriptionMoneyCheck::class)->violations()))->toBe([]);
});

function sweep(): void
{
    app(WhishCheckoutService::class)->recheckPendingSubscriptions();
}

function intentOf(string $externalId): WhishPaymentIntent
{
    return WhishPaymentIntent::query()->where('external_id', $externalId)->firstOrFail();
}

function latestExternalId(User $user): string
{
    return (string) WhishPaymentIntent::query()->where('initiated_by_user_id', $user->id)->latest('id')->value('external_id');
}

function overviewOf(User $user): array
{
    return test()->actingAs($user->refresh())->getJson('/api/physio/subscription')->assertOk()->json('data');
}

function patientsFor(User $user, int $count): void
{
    Patient::factory()->count($count)->create(['therapist_id' => $user->id]);
}

// ---------------------------------------------------------------- B. states

it('B04 B05 B06 reports days left and whether renewal is open, without adding days', function (string $endsAt, bool $locked): void {
    [$user, $profile] = payingTherapist($endsAt);

    $data = overviewOf($user);

    expect($data['subscribe_locked'])->toBe($locked)
        ->and($data['account']['has_active_subscription'])->toBeTrue()
        ->and(endsAt($profile))->toBe($endsAt);
})->with([
    'B04 more than 7 days' => ['2027-02-01 12:00:00', true],
    'B05 7 days left' => ['2026-12-20 12:00:00', false],
    'B06 1 day left' => ['2026-12-14 12:00:00', false],
]);

it('B09 keeps a cancelled plan working until its end date, with renewal open', function (): void {
    [$user, $profile] = payingTherapist('2027-02-01 12:00:00');
    $this->actingAs($user)->postJson('/api/physio/subscription/cancel')->assertOk();

    $data = overviewOf($user);

    expect($data['account']['is_cancelled_grace_period'])->toBeTrue()
        ->and($data['subscribe_locked'])->toBeFalse()
        ->and(endsAt($profile))->toBe('2027-02-01 12:00:00');
});

it('B11 renewing after a cancel adds to the paid end date', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2027-02-01 12:00:00');
    $this->actingAs($user)->postJson('/api/physio/subscription/cancel')->assertOk();

    checkout($user->refresh(), $plan)->assertOk();
    $statuses[latestExternalId($user)] = 'success';
    sweep();

    expect(endsAt($profile))->toBe('2027-03-03 12:00:00')
        ->and(Subscription::query()->where('therapist_id', $user->id)->latest('id')->value('status'))->toBe(SubscriptionStatus::Active);
});

it('B13 refuses to renew a plan the admin switched off', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    $plan->forceFill(['is_active' => false])->save();

    checkout($user, $plan)->assertUnprocessable();

    expect(WhishPaymentIntent::query()->count())->toBe(0)->and(endsAt($profile))->toBe('2026-12-20 12:00:00');
});

it('B14 gives a deactivated therapist no checkout', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, , $plan] = payingTherapist('2026-12-20 12:00:00');
    $user->forceFill(['is_active' => false])->save();

    expect(checkout($user, $plan)->status())->toBeGreaterThanOrEqual(400)
        ->and(WhishPaymentIntent::query()->count())->toBe(0);
});

// ---------------------------------------------------------------- C. change plan

it('C01 C02 a different plan starts today and warns first', function (float $price): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile] = payingTherapist('2026-12-20 12:00:00');
    $other = payablePlan($price);

    $card = collect(overviewOf($user)['plans'])->firstWhere('adds_to_current_end', false);
    expect($card)->not->toBeNull();

    checkout($user, $other)->assertOk();
    $statuses[latestExternalId($user)] = 'success';
    sweep();

    expect(endsAt($profile))->toBe('2027-01-12 12:00:00');
})->with(['C01 upgrade' => [60.0], 'C02 downgrade within limits' => [10.0]]);

it('C03 C04 refuses a downgrade below current use before any payment', function (string $limit): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile] = payingTherapist('2026-12-20 12:00:00');
    $small = payablePlan(10.0);

    if ($limit === 'patients') {
        $small->forceFill(['max_patients' => 1])->save();
        patientsFor($user, 2);
    } else {
        $small->forceFill(['max_storage_mb' => 1])->save();
        FileUsage::query()->create([
            'user_id' => $user->id, 'uploaded_by' => $user->id, 'source_type' => 'patient_document', 'source_id' => 1,
            'file_name' => 'large.pdf', 'file_size' => 5 * 1024 * 1024, 'file_path' => 'patients/1/large.pdf',
        ]);
    }

    checkout($user->refresh(), $small)->assertUnprocessable();

    expect(WhishPaymentIntent::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with(['C03 patients' => ['patients'], 'C04 storage' => ['storage']]);

it('C05 flags the payment when the limit is exceeded between checkout and confirmation', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    $admin = User::factory()->admin()->create();
    [$user, $profile] = payingTherapist('2026-12-20 12:00:00');
    $small = payablePlan(10.0);
    $small->forceFill(['max_patients' => 1])->save();

    checkout($user, $small)->assertOk();
    patientsFor($user->refresh(), 2);
    $statuses[latestExternalId($user)] = 'success';
    sweep();

    expect(intentOf(latestExternalId($user))->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and(endsAt($profile))->toBe('2026-12-20 12:00:00')
        ->and(noticesFor($admin))->toHaveCount(1)
        ->and(noticesFor($user))->toHaveCount(1);
});

it('C06 C07 charges the amount of the link, whatever the price or discount becomes later', function (string $change): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    $discount = $change === 'discount'
        ? DiscountSubscriptionPlan::query()->create(['subscription_plan_id' => $plan->id, 'discount_type' => 'percentage', 'discount_value' => 20, 'is_active' => true, 'expiry_date' => '2027-01-31', 'has_1_month' => true])
        : null;

    checkout($user, $plan)->assertOk();
    $id = latestExternalId($user);
    $asked = (float) intentOf($id)->amount;
    $discount === null ? $plan->forceFill(['price' => 99])->save() : $discount->forceFill(['is_active' => false])->save();
    $statuses[$id] = 'success';
    sweep();

    expect($asked)->toBe($discount === null ? 25.0 : 20.0)
        ->and((float) Payment::query()->where('transaction_id', $id)->value('amount'))->toBe($asked)
        ->and(endsAt($profile))->toBe('2027-01-19 12:00:00');
})->with(['C06 price change' => ['price'], 'C07 discount ends' => ['discount']]);

it('C08 gives no days when the plan is switched off after the link is made, and raises the task', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    $admin = User::factory()->admin()->create();
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');

    checkout($user, $plan)->assertOk();
    $plan->forceFill(['is_active' => false])->save();
    $statuses[latestExternalId($user)] = 'success';
    sweep();

    expect(endsAt($profile))->toBe('2026-12-20 12:00:00')
        ->and(noticesFor($admin))->toHaveCount(1)
        ->and(app(SubscriptionMoneyCheck::class)->violations()[2] ?? [])->toBe([]);
});

it('C09 refuses a free trial, switched off or zero price plan chosen by hand', function (array $attributes): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user] = payingTherapist('2026-12-20 12:00:00');
    $plan = payablePlan(25.0);
    $plan->forceFill($attributes)->save();

    checkout($user, $plan)->assertUnprocessable();

    expect(WhishPaymentIntent::query()->count())->toBe(0);
})->with([
    'trial' => [['is_free_trial' => true]],
    'switched off' => [['is_active' => false]],
    'zero price' => [['price' => 0]],
]);

// ---------------------------------------------------------------- D. payment

it('D02 changes nothing on a failed payment and says so', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();
    $id = latestExternalId($user);
    $statuses[$id] = 'failed';

    $this->get('/whish/callback/failure?externalId='.$id)->assertOk();
    $this->get('/whish/redirect/failure?externalId='.$id)->assertRedirect('/physio-dashboard/subscription');

    expect(intentOf($id)->status)->toBe(WhishPaymentIntentStatus::Failed)
        ->and(endsAt($profile))->toBe('2026-12-20 12:00:00')
        ->and(Payment::query()->count())->toBe(0);
});

it('D06 grants nothing for a success redirect without a real payment', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();

    $this->get('/whish/redirect/success?externalId='.latestExternalId($user))->assertRedirect('/physio-dashboard/subscription');
    overviewOf($user);

    expect(endsAt($profile))->toBe('2026-12-20 12:00:00')->and(Payment::query()->count())->toBe(0);
});

it('D07 applies one payment once whether the callback comes before, after, twice or never', function (string $order): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();
    $id = latestExternalId($user);
    $statuses[$id] = 'success';
    $callback = fn () => $this->get('/whish/callback/success?externalId='.$id)->assertOk();
    $redirect = fn () => $this->get('/whish/redirect/success?externalId='.$id)->assertRedirect();

    match ($order) {
        'before' => [$callback(), $redirect()],
        'after' => [$redirect(), $callback()],
        'twice' => [$callback(), $callback()],
        'never' => [$redirect(), sweep()],
    };
    sweep();

    expect(endsAt($profile))->toBe('2027-01-19 12:00:00')->and(Payment::query()->count())->toBe(1);
    Mail::assertQueued(SubscriptionReceiptMail::class, 1);
})->with(['before', 'after', 'twice', 'never']);

it('D08 H04 ignores a callback with an unknown reference, and a forged one for a real reference', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();

    $this->get('/whish/callback/success?externalId=tl_made_up')->assertOk();
    $this->get('/whish/callback/success')->assertOk();
    $this->get('/whish/callback/success?externalId='.latestExternalId($user).'&collectStatus=success&amount=25')->assertOk();

    expect(endsAt($profile))->toBe('2026-12-20 12:00:00')->and(Payment::query()->count())->toBe(0);
});

it('D08 pays the therapist who started the payment, whoever delivers the callback', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    [$other, $otherProfile] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();
    $id = latestExternalId($user);
    $statuses[$id] = 'success';

    $this->actingAs($other)->get('/whish/callback/success?externalId='.$id)->assertOk();

    expect(endsAt($profile))->toBe('2027-01-19 12:00:00')->and(endsAt($otherProfile))->toBe('2026-12-20 12:00:00');
});

it('D10 keeps the payment pending while Whish is down or answers badly', function (mixed $answer): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    pendingIntent($user, $plan, 'tl_bad');
    Http::fake(['*' => $answer]);

    sweep();

    expect(intentOf('tl_bad')->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and(endsAt($profile))->toBe('2026-12-20 12:00:00');
})->with([
    'server error' => [fn () => Http::response('down', 500)],
    'malformed' => [fn () => Http::response('<html>nope', 200)],
    'empty json' => [fn () => Http::response([], 200)],
    'timeout' => [fn () => fn () => throw new ConnectionException('timed out')],
]);

it('D10 refuses checkout with a clear message when Whish cannot make a link', function (): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    Http::fake(['*' => Http::response('down', 500)]);

    checkout($user, $plan)->assertUnprocessable()->assertJsonValidationErrors('subscription');

    expect(endsAt($profile))->toBe('2026-12-20 12:00:00');
});

it('D13 says contact us when production has no Whish, and grants nothing', function (): void {
    config(['services.whish.enabled' => false]);
    app()->detectEnvironment(fn (): string => 'production');
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');

    expect(overviewOf($user)['checkout_mode'])->toBe('contact');
    checkout($user, $plan)->assertUnprocessable();

    expect(endsAt($profile))->toBe('2026-12-20 12:00:00')->and(Payment::query()->count())->toBe(0);
});

it('D15 with purchases off, renewing is refused, cancelling works and a link already made still counts', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();
    $settings = app(AdminSettingService::class)->getOrCreate();
    $settings->forceFill(['plans_purchase_enabled' => false])->save();

    checkout($user->refresh(), $plan, 12)->assertUnprocessable();
    $this->actingAs($user)->postJson('/api/physio/subscription/cancel')->assertOk();
    $statuses[latestExternalId($user)] = 'success';
    sweep();

    expect(endsAt($profile))->toBe('2027-01-19 12:00:00');
});

it('D16 applies a payment once when the re-check runs twice or was stopped for a day', function (): void {
    $statuses = ['tl_late' => 'success'];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    pendingIntent($user, $plan, 'tl_late');

    $this->travel(25)->hours();
    $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();
    $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();

    expect(endsAt($profile))->toBe('2027-01-19 12:00:00')->and(Payment::query()->count())->toBe(1);
});

// ---------------------------------------------------------------- H. security

it('H01 takes price, days and therapist from the server, not the request', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, , $plan] = payingTherapist('2026-12-20 12:00:00');
    [$other] = payingTherapist('2026-12-20 12:00:00');

    $this->actingAs($user)->postJson('/api/physio/subscription', [
        'plan_id' => EncryptedId::encode((int) $plan->id), 'duration_months' => 1,
        'amount' => 1, 'price' => 1, 'days' => 999, 'therapist_id' => $other->id, 'therapist_user_id' => $other->id,
    ])->assertOk();

    $intent = WhishPaymentIntent::query()->latest('id')->firstOrFail();
    expect((float) $intent->amount)->toBe(25.0)
        ->and((int) $intent->initiated_by_user_id)->toBe((int) $user->id)
        ->and((int) $intent->context['therapist_user_id'])->toBe((int) $user->id);

    checkout($user->refresh(), $plan, 7)->assertUnprocessable();
    $this->actingAs($user)->postJson('/api/physio/subscription', ['plan_id' => (string) $plan->id, 'duration_months' => 1])->assertNotFound();
});

it('H03 refuses guests and patients on the subscription routes', function (): void {
    [, , $plan] = payingTherapist('2026-12-20 12:00:00');
    $patient = User::factory()->patient()->create();

    $this->getJson('/api/physio/subscription')->assertUnauthorized();
    $this->postJson('/api/physio/subscription')->assertUnauthorized();
    $this->actingAs($patient)->getJson('/api/physio/subscription')->assertForbidden();
    checkout($patient, $plan)->assertForbidden();
});

it('H05 writes no secret or payment link into the logs or error messages', function (): void {
    $logged = [];
    Log::listen(function ($message) use (&$logged): void {
        $logged[] = $message->message.' '.json_encode($message->context);
    });
    [$user, , $plan] = payingTherapist('2026-12-20 12:00:00');
    Http::fake(['*' => Http::response('down', 500)]);

    $response = checkout($user, $plan)->assertUnprocessable();
    pendingIntent($user, $plan, 'tl_log');
    sweep();
    $this->get('/whish/callback/success?externalId=tl_made_up');

    $everything = implode("\n", $logged).$response->getContent();
    expect($everything)->not->toContain('test-secret')->not->toContain('test-channel')->not->toContain('whish.money/pay');
});

it('H06 limits how fast checkout can be asked', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, , $plan] = payingTherapist('2026-12-20 12:00:00');

    $codes = array_map(fn () => checkout($user->refresh(), $plan)->status(), range(1, 12));

    expect($codes)->toContain(429)->and(array_slice($codes, 0, 10))->not->toContain(429);
});

// ---------------------------------------------------------------- I. messages

it('I01 I02 sends each payment message once, however many days the re-check keeps running', function (): void {
    $statuses = ['tl_i' => 'success'];
    fakeWhish($statuses);
    [$user, , $plan] = payingTherapist('2026-12-20 12:00:00', 'ar');
    pendingIntent($user, $plan, 'tl_i');

    foreach (range(1, 5) as $ignored) {
        $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();
        $this->travel(1)->days();
    }

    expect(noticesFor($user)->pluck('title')->all())->toBe(['تم تأكيد الدفع']);
    Mail::assertQueued(SubscriptionReceiptMail::class, 1);
});

it('X01 does not lose a payment made on a link that was replaced by a newer unpaid one', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    checkout($user, $plan)->assertOk();
    $first = latestExternalId($user);
    $this->travel(61)->minutes();
    checkout($user->refresh(), $plan)->assertOk();
    $statuses[$first] = 'success';

    sweep();

    expect(endsAt($profile))->toBe('2027-01-19 12:00:00')->and(Payment::query()->count())->toBe(1);
});

it('X02 still activates a payment Whish confirmed eight days after the link', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist('2026-12-20 12:00:00');
    pendingIntent($user, $plan, 'tl_old');
    $this->travel(8)->days();
    $statuses['tl_old'] = 'success';

    sweep();

    // Past the first week a link is still asked about once a day, seen paid or not.
    expect(endsAt($profile))->toBe(Carbon\Carbon::parse('2026-12-20 12:00:00')->addDays(30)->toDateTimeString());
    $this->get('/whish/callback/success?externalId=tl_old')->assertOk();
    expect(Payment::query()->count())->toBe(1);
});
