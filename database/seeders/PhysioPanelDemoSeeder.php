<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Seeders\FullDemo\FullDemoScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Seed every physio-dashboard surface for physio@example.com (testing).
 *
 * Prerequisites (DatabaseSeeder / opt-in below): plans, therapist account, patients.
 *
 * Page coverage:
 * - Dashboard / Patients / Patient folders (profile, cases, session, assessments,
 *   medical / surgical / rehab history, documents)
 * - Appointments
 * - Exercises + Exercise details
 * - Templates (+ custom)
 * - Analysis
 * - Finance → Income statement
 * - Finance → Billing & usage (payments + storage)
 * - System → Subscription (active plan + payment history)
 * - System → Notifications
 * - System → Settings (profile + storage meter; devices come from real logins)
 *
 * Usage:
 *   php artisan db:seed --class=PhysioPanelDemoSeeder
 */
class PhysioPanelDemoSeeder extends Seeder
{
    private const string PAYMENT_MARKER = 'demo-physio-panel-';

    public function run(): void
    {
        $this->ensureAccountAndPatients();

        $this->call(DemoLibrarySeeder::class);
        $this->call(DemoClinicalSeeder::class);
        $this->call(DemoAnalyticsSeeder::class);
        $this->call(TransactionTestSeeder::class);

        $this->seedBillingPayments();
        $this->seedPhysioStorageUsage();

        $this->printCoverageSummary();
    }

    private function ensureAccountAndPatients(): void
    {
        if (User::query()->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)->doesntExist()) {
            $this->call(SubscriptionPlanSeeder::class);
            $this->call(AddonCatalogSeeder::class);
            $this->call(DemoTherapistAccountSeeder::class);
        }

        if (User::query()->where('email', PatientSeeder::DEMO_PATIENT_EMAIL)->doesntExist()) {
            $this->call(PatientSeeder::class);
        }
    }

    /**
     * Billing & Subscription payment tables — paid / failed / pending / overdue rows.
     */
    private function seedBillingPayments(): void
    {
        $therapist = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapist === null) {
            return;
        }

        $subscription = Subscription::query()
            ->where('therapist_id', $therapist->id)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            $this->command?->warn('No subscription for physio@example.com — skip billing payments.');

            return;
        }

        if (Payment::query()
            ->where('transaction_id', 'like', self::PAYMENT_MARKER.'%')
            ->exists()) {
            return;
        }

        $amount = (float) ($subscription->total_price ?: 49.00);
        $year = (int) Carbon::parse(FullDemoScale::DATE_START)->year;

        $rows = [
            [
                'status' => PaymentStatus::Paid,
                'paid_at' => Carbon::create($year, 1, 5, 10, 0),
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0105',
                'notes' => 'Starter plan — January renewal',
            ],
            [
                'status' => PaymentStatus::Paid,
                'paid_at' => Carbon::create($year, 2, 5, 10, 0),
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0205',
                'notes' => 'Starter plan — February renewal',
            ],
            [
                'status' => PaymentStatus::Failed,
                'paid_at' => null,
                'failed_at' => Carbon::create($year, 3, 5, 10, 15),
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0305',
                'notes' => 'Card declined — March attempt',
            ],
            [
                'status' => PaymentStatus::Paid,
                'paid_at' => Carbon::create($year, 3, 6, 9, 0),
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0306',
                'notes' => 'Retry succeeded after March decline',
            ],
            [
                'status' => PaymentStatus::Paid,
                'paid_at' => Carbon::create($year, 4, 5, 10, 0),
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0405',
                'notes' => 'Starter plan — April renewal',
            ],
            [
                'status' => PaymentStatus::Paid,
                'paid_at' => Carbon::create($year, 5, 5, 10, 0),
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0505',
                'notes' => 'Starter plan — May renewal',
            ],
            [
                'status' => PaymentStatus::Overdue,
                'paid_at' => null,
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0605',
                'notes' => 'June invoice overdue (demo)',
            ],
            [
                'status' => PaymentStatus::Pending,
                'paid_at' => null,
                'failed_at' => null,
                'amount' => $amount,
                'invoice' => 'INV-PHYSIO-0705',
                'notes' => 'July renewal pending (demo)',
            ],
        ];

        foreach ($rows as $index => $row) {
            Payment::query()->create([
                'subscription_id' => $subscription->id,
                'amount' => $row['amount'],
                'currency' => 'USD',
                'payment_provider' => 'demo',
                'transaction_id' => self::PAYMENT_MARKER.Str::padLeft((string) ($index + 1), 2, '0').'-'.Str::uuid()->toString(),
                'status' => $row['status'],
                'paid_at' => $row['paid_at'],
                'failed_at' => $row['failed_at'],
                'invoice_number' => $row['invoice'],
                'notes' => $row['notes'],
                'provider_response' => ['mode' => 'demo', 'source' => 'PhysioPanelDemoSeeder'],
                'created_at' => $row['paid_at'] ?? $row['failed_at'] ?? Carbon::create($year, 6, 5),
                'updated_at' => $row['paid_at'] ?? $row['failed_at'] ?? Carbon::create($year, 6, 5),
            ]);
        }

        $this->command?->info('Seeded '.count($rows).' billing payments for physio@example.com.');
    }

    private function seedPhysioStorageUsage(): void
    {
        $physio = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        $profile = $physio?->therapistProfile;

        if ($profile === null) {
            return;
        }

        // Keep meaningful usage for Billing charts; bump only when still near-empty.
        if ((int) $profile->storage_used_bytes >= (int) round(1.5 * 1024 * 1024 * 1024)) {
            return;
        }

        $quotaMb = max(5120, (int) ($profile->max_storage ?: 5120));
        $usedBytes = (int) round(2.0 * 1024 * 1024 * 1024);

        $profile->update([
            'max_storage' => $quotaMb,
            'storage_used_bytes' => $usedBytes,
        ]);

        Cache::forget("therapist:{$profile->id}:storage_used_bytes");
        Cache::forget('admin:storage:stats');
    }

    private function printCoverageSummary(): void
    {
        $therapist = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapist === null || $this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->info('Physio panel demo ready — login: physio@example.com / password');
        $this->command->table(
            ['Route', 'Surface'],
            [
                ['/physio-dashboard', 'Dashboard'],
                ['/physio-dashboard/patients', 'Patients (+ folders via patient1)'],
                ['/physio-dashboard/appointments', 'Appointments'],
                ['/physio-dashboard/exercises', 'Exercises'],
                ['/physio-dashboard/templates', 'Templates'],
                ['/physio-dashboard/analysis', 'Analysis'],
                ['/physio-dashboard/income-statement', 'Income statement'],
                ['/physio-dashboard/billing', 'Billing & usage'],
                ['/physio-dashboard/subscription', 'Subscription'],
                ['/physio-dashboard/notifications', 'Notifications'],
                ['/physio-dashboard/settings', 'Settings'],
            ],
        );
    }
}
