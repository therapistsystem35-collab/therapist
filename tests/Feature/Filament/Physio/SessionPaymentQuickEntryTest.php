<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionPaymentModal;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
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
    (new TransactionCategorySeeder)->run();
});

describe('Log Session', function (): void {
    it('saves a session without creating a transaction', function (): void {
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
            ->call('createSession')
            ->assertHasNoErrors()
            ->assertNotified();

        expect(WorkoutSession::query()->where('injury_id', $case->id)->count())->toBe(2)
            ->and(Transaction::query()->where('therapist_id', $user->id)->count())->toBe($before);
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
});

describe('SessionPaymentModal', function (): void {
    it('creates a Session Fees transaction from the payment modal', function (): void {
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
            ->assertSee('Not paid yet');

        Livewire::test(SessionPaymentModal::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '100')
            ->set('paymentForm.transactionDate', $paymentDate)
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertDispatched('session-payment-recorded')
            ->assertDispatched('close-session-payment-modal');

        $category = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('name', 'Session Fees')
            ->first();

        $transaction = Transaction::query()->where('therapist_id', $user->id)->first();

        expect($transaction)->not->toBeNull()
            ->and((int) $transaction->transaction_category_id)->toBe((int) $category->id)
            ->and((int) $transaction->patient_id)->toBe((int) $patient->id)
            ->and($transaction->session_date?->format('Y-m-d'))->toBe($session->session_date->format('Y-m-d'))
            ->and((float) $transaction->amount)->toBe(100.0)
            ->and($transaction->description)->toContain($patient?->fullName() ?? '')
            ->and($transaction->description)->toContain($session->session_date->format('Y-m-d'));
    });

    it('accepts alpine amount and date args on saveSessionPayment', function (): void {
        $user = sessionPaymentTherapist('detail-pay-args@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $paymentDate = now()->format('Y-m-d');

        Livewire::test(SessionPaymentModal::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('saveSessionPayment', '75.50', $paymentDate)
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertDispatched('session-payment-recorded');

        $transaction = Transaction::query()->where('therapist_id', $user->id)->first();

        expect($transaction)->not->toBeNull()
            ->and((float) $transaction->amount)->toBe(75.5)
            ->and($transaction->transaction_date?->format('Y-m-d'))->toBe($paymentDate);
    });

    it('updates the paid badge from zero to one then two payments', function (): void {
        $user = sessionPaymentTherapist('detail-badge@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $params = [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ];

        $panel = Livewire::test(CaseSessionPanel::class, $params);
        $panel->assertSee('Not paid yet');

        $modal = Livewire::test(SessionPaymentModal::class, $params);

        $modal
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '50')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertDispatched('session-payment-recorded');

        $panel
            ->dispatch('session-payment-recorded')
            ->assertDontSee('Not paid yet')
            ->assertSee('Paid:')
            ->assertSee('1 payment');

        $modal
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '60')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertDispatched('session-payment-recorded');

        $panel
            ->dispatch('session-payment-recorded')
            ->assertSee('2 payments')
            ->assertSee('110.00');
    });

    it('hides Add Payment on a closed case and blocks payment writes', function (): void {
        $user = sessionPaymentTherapist('detail-closed@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user, closed: true);
        $this->actingAs($user);

        Livewire::test(CaseSessionPanel::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->assertSuccessful()
            ->assertDontSee('Add Payment');

        Livewire::test(SessionPaymentModal::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('preparePaymentModal')
            ->assertNotDispatched('session-payment-modal-opened')
            ->call('saveSessionPayment')
            ->assertNotified();

        expect(Transaction::query()->where('therapist_id', $user->id)->count())->toBe(0);
    });

    it('allows recording more than one payment for the same session', function (): void {
        $user = sessionPaymentTherapist('detail-repeat@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $component = Livewire::test(SessionPaymentModal::class, [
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

        Livewire::test(SessionPaymentModal::class, [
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
            ->assertNotDispatched('close-session-payment-modal')
            ->assertNotDispatched('session-payment-recorded');

        expect(Transaction::query()->where('therapist_id', $user->id)->count())->toBe(0);
    });

    it('dispatches session-payment-modal-opened when preparing the payment modal', function (): void {
        $user = sessionPaymentTherapist('detail-pay-open@example.com');
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        Livewire::test(SessionPaymentModal::class, [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ])
            ->call('preparePaymentModal')
            ->assertDispatched('session-payment-modal-opened', sessionId: (int) $session->id);
    });

    it('records session payment in USD for therapists with LBP display currency', function (): void {
        $user = sessionPaymentTherapist('detail-pay-lbp-usd@example.com');
        $user->therapistProfile->update(['currency' => 'LBP', 'lbp_rate' => 90000]);
        ['patient' => $patient, 'case' => $case, 'session' => $session] = sessionPaymentFixture($user);
        $this->actingAs($user);

        $params = [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'sessionId' => (int) $session->id,
        ];

        Livewire::test(SessionPaymentModal::class, $params)
            ->call('resetPaymentForm')
            ->set('paymentForm.amount', '30')
            ->set('paymentForm.transactionDate', now()->format('Y-m-d'))
            ->call('saveSessionPayment')
            ->assertHasNoErrors()
            ->assertNotified()
            ->assertDispatched('session-payment-recorded')
            ->assertDispatched('close-session-payment-modal');

        Livewire::test(CaseSessionPanel::class, $params)
            ->assertSee('$30.00');

        $transaction = Transaction::query()->where('therapist_id', $user->id)->first();

        expect($transaction)->not->toBeNull()
            ->and((float) $transaction->amount)->toBe(30.0);
    });
});
