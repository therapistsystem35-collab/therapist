<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Finance\Actions\RecordSessionPaymentAction;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function sessionPaymentTherapist(string $email = 'session-pay@example.com'): User
{
    $user = User::factory()->therapist()->create(['email' => $email]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'currency' => 'USD',
    ]);

    return $user;
}

function sessionPaymentFixture(User $user, bool $closed = false): array
{
    $patient = makePatient((int) $user->id);
    $caseFactory = Injury::factory()->forPatient($patient);
    $case = ($closed ? $caseFactory->closed() : $caseFactory)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'ACL Rehab',
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
    ]);

    return compact('patient', 'case', 'session');
}

beforeEach(function (): void {
    (new TransactionCategorySeeder())->run();
});

describe('Log Session optional payment', function (): void {
    it('saves a session without creating a transaction when payment is off', function (): void {
        $user = sessionPaymentTherapist('pay-off@example.com');
        ['patient' => $patient, 'case' => $case] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $before = Transaction::query()->where('therapist_id', $user->id)->count();

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openSessionModal')
            ->assertSet('sessionForm_duration', 45)
            ->assertSet('sessionForm_date', now()->format('Y-m-d'))
            ->set('sessionForm_date', now()->format('Y-m-d'))
            ->set('sessionForm_duration', 45)
            ->set('sessionForm_paymentEnabled', false)
            ->call('createSession')
            ->assertHasNoErrors()
            ->assertNotified();

        expect(WorkoutSession::query()->where('injury_id', $case->id)->count())->toBe(2)
            ->and(Transaction::query()->where('therapist_id', $user->id)->count())->toBe($before);
    });

    it('defaults payment date to today when patient paid is enabled', function (): void {
        Carbon::setTestNow('2026-08-15 10:00:00');

        $user = sessionPaymentTherapist('pay-date-default@example.com');
        ['patient' => $patient, 'case' => $case] = sessionPaymentFixture($user);
        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openSessionModal')
            ->set('sessionForm_date', '2026-08-10')
            ->set('sessionForm_paymentEnabled', true)
            ->assertSet('sessionForm_paymentDate', '2026-08-15');

        Carbon::setTestNow();
    });

    it('creates a Session Fees income transaction when payment is on', function (): void {
        $user = sessionPaymentTherapist('pay-on@example.com');
        ['patient' => $patient, 'case' => $case] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $sessionDate = now()->format('Y-m-d');
        $paymentDate = now()->subDays(1)->format('Y-m-d');

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openSessionModal')
            ->set('sessionForm_date', $sessionDate)
            ->set('sessionForm_duration', 60)
            ->set('sessionForm_paymentEnabled', true)
            ->set('sessionForm_paymentAmount', 75.5)
            ->set('sessionForm_paymentDate', $paymentDate)
            ->call('createSession')
            ->assertHasNoErrors()
            ->assertNotified();

        $category = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('type', 'income')
            ->where('name', 'Session Fees')
            ->first();

        $transaction = Transaction::query()
            ->where('therapist_id', $user->id)
            ->latest('id')
            ->first();

        expect($category)->not->toBeNull()
            ->and($transaction)->not->toBeNull()
            ->and((int) $transaction->transaction_category_id)->toBe((int) $category->id)
            ->and($transaction->type)->toBe(TransactionType::Income)
            ->and((float) $transaction->amount)->toBe(75.5)
            ->and($transaction->transaction_date->format('Y-m-d'))->toBe($paymentDate)
            ->and($transaction->description)->toBe(
                'Session fee — '.$patient->fullName().' — '.$sessionDate
            )
            ->and((int) $transaction->therapist_id)->toBe((int) $user->id);
    });

    it('rejects payment amount <= 0 and does not create session or transaction', function (): void {
        $user = sessionPaymentTherapist('pay-zero@example.com');
        ['patient' => $patient, 'case' => $case] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $sessionsBefore = WorkoutSession::query()->where('injury_id', $case->id)->count();
        $txBefore = Transaction::query()->where('therapist_id', $user->id)->count();

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openSessionModal')
            ->set('sessionForm_date', now()->format('Y-m-d'))
            ->set('sessionForm_paymentEnabled', true)
            ->set('sessionForm_paymentAmount', 0)
            ->set('sessionForm_paymentDate', now()->format('Y-m-d'))
            ->call('createSession')
            ->assertHasErrors(['sessionForm_paymentAmount']);

        expect(WorkoutSession::query()->where('injury_id', $case->id)->count())->toBe($sessionsBefore)
            ->and(Transaction::query()->where('therapist_id', $user->id)->count())->toBe($txBefore);
    });

    it('rejects negative duration without creating a session', function (): void {
        $user = sessionPaymentTherapist('pay-invalid-fields@example.com');
        ['patient' => $patient, 'case' => $case] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $sessionsBefore = WorkoutSession::query()->where('injury_id', $case->id)->count();

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openSessionModal')
            ->set('sessionForm_date', now()->format('Y-m-d'))
            ->set('sessionForm_duration', -5)
            ->call('createSession')
            ->assertHasErrors([
                'sessionForm_duration',
            ])
            ->assertSet('showSessionModal', true);

        expect(WorkoutSession::query()->where('injury_id', $case->id)->count())->toBe($sessionsBefore);
    });

    it('keeps the session when payment recording fails after save', function (): void {
        $user = sessionPaymentTherapist('pay-fail@example.com');
        ['patient' => $patient, 'case' => $case] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $this->mock(RecordSessionPaymentAction::class, function ($mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(ValidationException::withMessages([
                    'amount' => 'Amount must be greater than zero.',
                ]));
        });

        $sessionsBefore = WorkoutSession::query()->where('injury_id', $case->id)->count();

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openSessionModal')
            ->set('sessionForm_date', now()->format('Y-m-d'))
            ->set('sessionForm_paymentEnabled', true)
            ->set('sessionForm_paymentAmount', 40)
            ->set('sessionForm_paymentDate', now()->format('Y-m-d'))
            ->call('createSession')
            ->assertHasNoErrors()
            ->assertNotified();

        expect(WorkoutSession::query()->where('injury_id', $case->id)->count())->toBe($sessionsBefore + 1)
            ->and(Transaction::query()->where('therapist_id', $user->id)->count())->toBe(0);
    });
});

describe('Session panel Add Payment', function (): void {
    it('creates a Session Fees transaction from the session panel', function (): void {
        $user = sessionPaymentTherapist('detail-pay@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $paymentDate = now()->format('Y-m-d');

        Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->assertSee('Add Payment')
            ->assertSee('Not paid yet')
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '100')
            ->set('paymentForm.transactionDate', $paymentDate)
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertDispatched('close-session-payment-modal');

        $category = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('name', 'Session Fees')
            ->first();

        $transaction = Transaction::query()->where('therapist_id', $user->id)->first();

        expect($transaction)->not->toBeNull()
            ->and((int) $transaction->transaction_category_id)->toBe((int) $category->id)
            ->and((float) $transaction->amount)->toBe(100.0)
            ->and($transaction->description)->toContain($patient->fullName())
            ->and($transaction->description)->toContain($session->session_date->format('Y-m-d'));
    });

    it('updates the paid badge from zero to one then two payments', function (): void {
        $user = sessionPaymentTherapist('detail-badge@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $component = Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ]);

        $component->assertSee('Not paid yet');

        $component
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '50')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertDontSee('Not paid yet')
            ->assertSee('Paid:')
            ->assertSee('1 payment');

        $component
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '60')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertSee('2 payments')
            ->assertSee('110.00');
    });

    it('hides Add Payment on a closed case', function (): void {
        $user = sessionPaymentTherapist('detail-closed@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user, closed: true);
        $this->actingAs($user);

        Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->assertSuccessful()
            ->assertDontSee('Add Payment')
            ->call('preparePaymentModal')
            ->assertNotDispatched('open-session-payment-modal')
            ->call('saveSessionPayment')
            ->assertNotified();

        expect(Transaction::query()->where('therapist_id', $user->id)->count())->toBe(0);
    });

    it('allows recording more than one payment for the same session', function (): void {
        $user = sessionPaymentTherapist('detail-repeat@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $component = Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ]);

        foreach (['50', '25'] as $amount) {
            $component
                ->call('resetPaymentForm')
                ->set('paymentForm.amount', $amount)
                ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
                ->call('saveSessionPayment')
                ->assertHasNoErrors();
        }

        expect(Transaction::query()->where('therapist_id', $user->id)->count())->toBe(2);
    });

    it('shows inline validation errors when payment amount is invalid', function (): void {
        $user = sessionPaymentTherapist('detail-pay-invalid@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '0')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasErrors(['paymentForm.amount'])
            ->assertSee('Amount must be greater than zero.')
            ->assertNotDispatched('close-session-payment-modal');

        expect(Transaction::query()->where('therapist_id', $user->id)->count())->toBe(0);
    });

    it('dispatches open-session-payment-modal when preparing the payment modal', function (): void {
        $user = sessionPaymentTherapist('detail-pay-open@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('preparePaymentModal')
            ->assertDispatched('open-session-payment-modal', sessionId: (int) $session->id);
    });

    it('records session payment in USD for therapists with LBP display currency', function (): void {
        $user = sessionPaymentTherapist('detail-pay-lbp-usd@example.com');
        $user->therapistProfile->update(['currency' => 'LBP', 'lbp_rate' => 90000]);
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '30')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertDispatched('close-session-payment-modal')
            ->assertSee('$30.00');

        $transaction = Transaction::query()->where('therapist_id', $user->id)->first();

        expect($transaction)->not->toBeNull()
            ->and((float) $transaction->amount)->toBe(30.0);
    });
});
