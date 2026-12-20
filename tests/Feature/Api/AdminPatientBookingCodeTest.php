<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * @return array{user: User, patient: Patient, url: string, code: string}
 */
function adminBookingCodeContext(): array
{
    $user = User::factory()->patient()->create(['phone' => '+96170333444', 'account_claimed_at' => now(), 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $patient = Patient::factory()->create(['user_id' => $user->id]);
    $code = (string) app(AccountBookingCodeService::class)->assignIfMissing($user);

    return ['user' => $user, 'patient' => $patient, 'url' => '/api/admin/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)), 'code' => $code];
}

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the admin the account code on the patient page, never a therapist', function (): void {
    ['patient' => $patient, 'url' => $url, 'code' => $code] = adminBookingCodeContext();

    $this->actingAs(User::factory()->admin()->create())->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.booking_code.value', $code)
        ->assertJsonPath('data.booking_code.can_regenerate', true)
        ->assertJsonMissingPath('data.therapists.0.booking_code');

    $this->actingAs(User::query()->findOrFail($patient->therapist_id))->getJson($url)->assertForbidden();
});

it('regenerates the code for an admin: the old one stops at once and one audit row records who and when, not the code', function (): void {
    ['user' => $user, 'url' => $url, 'code' => $old] = adminBookingCodeContext();
    $admin = User::factory()->admin()->create();
    $service = app(AccountBookingCodeService::class);

    $new = (string) $this->actingAs($admin)->postJson($url.'/booking-code')->assertOk()->json('data.booking_code');

    $user->refresh();
    expect($new)->not->toBe($old)
        ->and($service->verify($user, $old))->toBeFalse()
        ->and($service->verify($user, $new))->toBeTrue();

    $rows = AuditLog::query()->where('action', 'patient.booking_code_regenerated')->get();
    expect($rows)->toHaveCount(1)
        ->and((int) $rows->first()->user_id)->toBe((int) $admin->id)
        ->and($rows->first()->created_at)->not->toBeNull()
        ->and((int) $rows->first()->entity_id)->toBe((int) $user->id)
        ->and(AuditLog::query()->get()->toJson())->not->toContain($old)->not->toContain($new);
});

it('refuses regenerate to a therapist and a patient', function (): void {
    ['patient' => $patient, 'user' => $user, 'url' => $url] = adminBookingCodeContext();

    $this->actingAs(User::query()->findOrFail($patient->therapist_id))->postJson($url.'/booking-code')->assertForbidden();
    $this->actingAs($user)->postJson($url.'/booking-code')->assertForbidden();
});

it('answers 429 on the sixth new code for one account in an hour', function (): void {
    ['user' => $user, 'url' => $url] = adminBookingCodeContext();
    RateLimiter::clear('admin-booking-code:'.$user->id);
    $admin = User::factory()->admin()->create();

    foreach (range(1, 5) as $ignored) {
        $this->actingAs($admin)->postJson($url.'/booking-code')->assertOk();
    }

    $this->actingAs($admin)->postJson($url.'/booking-code')->assertStatus(429);
});

it('answers 422 for an account that is not activated (random creation password, link sent but unused)', function (): void {
    $user = User::factory()->patient()->create(['account_claimed_at' => null, 'portal_enabled_at' => now(), 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $patient = Patient::factory()->create(['user_id' => $user->id]);
    $url = '/api/admin/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id));
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson($url.'/booking-code')->assertUnprocessable();
    $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('data.booking_code.can_regenerate', false)->assertJsonPath('data.booking_code.value', null);
    expect($user->refresh()->booking_code_hash)->toBeNull();
});

it('creates a code on regenerate for a claimed account that has none (200)', function (): void {
    $user = User::factory()->patient()->create(['account_claimed_at' => now(), 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $patient = Patient::factory()->create(['user_id' => $user->id]);
    $url = '/api/admin/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id));

    $code = (string) $this->actingAs(User::factory()->admin()->create())->postJson($url.'/booking-code')->assertOk()->json('data.booking_code');

    expect($code)->not->toBe('')
        ->and(app(AccountBookingCodeService::class)->verify($user->refresh(), $code))->toBeTrue();
});
