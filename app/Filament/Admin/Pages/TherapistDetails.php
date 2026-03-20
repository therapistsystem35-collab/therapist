<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;

class TherapistDetails extends Page
{
    public ?int $therapistId = null;

    public string $therapistName = 'Dr. Maya Chen';
    public string $therapistEmail = 'maya.chen@example.com';
    public string $therapistAvatarInitials = 'MC';

    public string $accountStatus = 'Active';
    public string $verificationStatus = 'Verified';
    public string $subscriptionPlan = 'Professional';
    public string $subscriptionStatus = 'Active';
    public string $paymentStatus = 'Paid';

    public int $totalPatients = 42;
    public string $storageUsed = '620 GB';
    public string $storageLimit = '1 TB';
    public int $storagePercent = 62;

    public string $specialty = 'Orthopedics';
    public string $registrationDate = '2025-02-14';
    public string $lastActivity = 'Today · 2:14 PM';

    public string $renewalDate = '2026-06-30';
    public string $licenseReviewNotes = 'Reviewed by credentialing team. No issues detected.';

    protected static ?string $slug = 'therapist-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.therapist-details';

    public function mount(): void
    {
        $this->therapistId = (int) request()->get('therapist_id', 1);

        // UI-only dataset (no database calls).
        $profiles = [
            1 => [
                'name' => 'Dr. Maya Chen',
                'email' => 'maya.chen@example.com',
                'initials' => 'MC',
                'accountStatus' => 'Active',
                'verificationStatus' => 'Verified',
                'subscriptionPlan' => 'Professional',
                'subscriptionStatus' => 'Active',
                'paymentStatus' => 'Paid',
                'totalPatients' => 42,
                'storageUsed' => '620 GB',
                'storageLimit' => '1 TB',
                'storagePercent' => 62,
                'specialty' => 'Orthopedics',
                'registrationDate' => '2025-02-14',
                'lastActivity' => 'Today · 2:14 PM',
                'renewalDate' => '2026-06-30',
                'licenseReviewNotes' => 'Reviewed by credentialing team. No issues detected.',
            ],
            2 => [
                'name' => 'Dr. Ethan Brooks',
                'email' => 'ethan.brooks@example.com',
                'initials' => 'EB',
                'accountStatus' => 'Suspended',
                'verificationStatus' => 'Pending',
                'subscriptionPlan' => 'Basic',
                'subscriptionStatus' => 'Trial',
                'paymentStatus' => 'Trial · Not billed yet',
                'totalPatients' => 15,
                'storageUsed' => '870 GB',
                'storageLimit' => '1 TB',
                'storagePercent' => 87,
                'specialty' => 'Sports Rehab',
                'registrationDate' => '2025-05-03',
                'lastActivity' => 'Yesterday · 9:42 AM',
                'renewalDate' => '2026-03-12',
                'licenseReviewNotes' => 'Awaiting document verification. Please confirm license pages.',
            ],
            3 => [
                'name' => 'Dr. Sofia Alvarez',
                'email' => 'sofia.alvarez@example.com',
                'initials' => 'SA',
                'accountStatus' => 'Suspended',
                'verificationStatus' => 'Rejected',
                'subscriptionPlan' => 'Basic',
                'subscriptionStatus' => 'Expired',
                'paymentStatus' => 'Overdue',
                'totalPatients' => 33,
                'storageUsed' => '1.9 TB',
                'storageLimit' => '2 TB',
                'storagePercent' => 95,
                'specialty' => 'Chronic pain',
                'registrationDate' => '2024-10-21',
                'lastActivity' => '3 days ago · 5:18 PM',
                'renewalDate' => '2026-01-08',
                'licenseReviewNotes' => 'License rejected: mismatch between issue date and provided documents.',
            ],
            4 => [
                'name' => 'Dr. Noah Patel',
                'email' => 'noah.patel@example.com',
                'initials' => 'NP',
                'accountStatus' => 'Active',
                'verificationStatus' => 'Verified',
                'subscriptionPlan' => 'Enterprise',
                'subscriptionStatus' => 'Active',
                'paymentStatus' => 'Paid',
                'totalPatients' => 65,
                'storageUsed' => '3.2 TB',
                'storageLimit' => '4 TB',
                'storagePercent' => 80,
                'specialty' => 'Neuro rehab',
                'registrationDate' => '2024-08-30',
                'lastActivity' => 'Today · 8:05 AM',
                'renewalDate' => '2026-09-22',
                'licenseReviewNotes' => 'Verified: all credential pages and ID match.',
            ],
            5 => [
                'name' => 'Dr. Amara Johnson',
                'email' => 'amara.johnson@example.com',
                'initials' => 'AJ',
                'accountStatus' => 'Active',
                'verificationStatus' => 'Pending',
                'subscriptionPlan' => 'Professional',
                'subscriptionStatus' => 'Expired',
                'paymentStatus' => 'Past due',
                'totalPatients' => 24,
                'storageUsed' => '950 GB',
                'storageLimit' => '1 TB',
                'storagePercent' => 95,
                'specialty' => 'Cardio rehab',
                'registrationDate' => '2025-01-09',
                'lastActivity' => '1 week ago · 11:26 AM',
                'renewalDate' => '2026-02-17',
                'licenseReviewNotes' => 'Verification in progress. Awaiting response from supporting authority.',
            ],
            6 => [
                'name' => 'Dr. Liam Wright',
                'email' => 'liam.wright@example.com',
                'initials' => 'LW',
                'accountStatus' => 'Active',
                'verificationStatus' => 'Verified',
                'subscriptionPlan' => 'Basic',
                'subscriptionStatus' => 'Active',
                'paymentStatus' => 'Paid',
                'totalPatients' => 12,
                'storageUsed' => '120 GB',
                'storageLimit' => '500 GB',
                'storagePercent' => 24,
                'specialty' => 'Mobility',
                'registrationDate' => '2025-06-18',
                'lastActivity' => 'Today · 4:33 PM',
                'renewalDate' => '2026-08-05',
                'licenseReviewNotes' => 'Verified and approved. Document storage is within threshold.',
            ],
        ];

        $profile = $profiles[$this->therapistId] ?? $profiles[1];

        $this->therapistName = $profile['name'];
        $this->therapistEmail = $profile['email'];
        $this->therapistAvatarInitials = $profile['initials'];

        $this->accountStatus = $profile['accountStatus'];
        $this->verificationStatus = $profile['verificationStatus'];
        $this->subscriptionPlan = $profile['subscriptionPlan'];
        $this->subscriptionStatus = $profile['subscriptionStatus'];
        $this->paymentStatus = $profile['paymentStatus'];

        $this->totalPatients = (int) $profile['totalPatients'];
        $this->storageUsed = $profile['storageUsed'];
        $this->storageLimit = $profile['storageLimit'];
        $this->storagePercent = (int) $profile['storagePercent'];

        $this->specialty = $profile['specialty'];
        $this->registrationDate = $profile['registrationDate'];
        $this->lastActivity = $profile['lastActivity'];

        $this->renewalDate = $profile['renewalDate'];
        $this->licenseReviewNotes = $profile['licenseReviewNotes'];
    }

    public function getTitle(): string
    {
        return 'Therapist Details';
    }

    public function getBreadcrumbs(): array
    {
        return [
            Therapists::getUrl(panel: 'admin') => 'Therapists',
            null => $this->therapistName,
        ];
    }
}

