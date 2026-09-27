<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo contact submissions for the Admin Contact Submissions page.
 *
 * Login: admin@example.com / password → /admin-dashboard/contact-submissions
 *
 * Idempotent — re-run safely; replaces only rows seeded by this class.
 *
 * php artisan db:seed --class=ContactSubmissionSeeder
 */
class ContactSubmissionSeeder extends Seeder
{
    public const EMAIL_DOMAIN = '@contact-seed.example';

    private const SEED_MARKER = 'contact-submission-seed';

    public function run(): void
    {
        $this->removePreviousSeedBatch();

        $now = Carbon::now();

        $rows = [
            [
                'name' => 'Maya Khoury',
                'email' => 'maya.khoury'.self::EMAIL_DOMAIN,
                'phone' => '+961 70 111 222',
                'enquiry_type' => ContactEnquiryType::RequestAccess,
                'subject' => 'Request access for our physiotherapy clinic',
                'message' => 'We run a 6-therapist clinic in Beirut and would like to evaluate TheraLink for appointments and patient records. Could someone guide us through onboarding?',
                'submitted_at' => $now->copy()->subDays(1)->setTime(9, 15),
            ],
            [
                'name' => 'Omar Fadel',
                'email' => 'omar.fadel'.self::EMAIL_DOMAIN,
                'phone' => '+961 3 456 789',
                'enquiry_type' => ContactEnquiryType::PlansAndPricing,
                'subject' => 'Plans for a growing practice',
                'message' => 'Could you share pricing for a practice expecting around 120 active patients? We need clarity on storage limits and whether multiple therapists can share one workspace.',
                'submitted_at' => $now->copy()->subDays(3)->setTime(14, 40),
            ],
            [
                'name' => 'Lina Saadeh',
                'email' => 'lina.saadeh'.self::EMAIL_DOMAIN,
                'phone' => '+961 76 555 010',
                'enquiry_type' => ContactEnquiryType::AccountHelp,
                'subject' => 'Therapist cannot sign in after activation',
                'message' => 'One of our therapists completed WhatsApp activation but sees an expired link message when opening the portal. Can support reset the invitation?',
                'submitted_at' => $now->copy()->subDays(5)->setTime(11, 5),
            ],
            [
                'name' => 'Karim Nassar',
                'email' => 'karim.nassar'.self::EMAIL_DOMAIN,
                'phone' => '+961 71 888 333',
                'enquiry_type' => ContactEnquiryType::ProductQuestion,
                'subject' => 'Patient portal visibility',
                'message' => 'Do patients see session notes in full or only reports prepared for them? We need to explain this clearly to new patients.',
                'submitted_at' => $now->copy()->subDays(8)->setTime(16, 20),
            ],
            [
                'name' => 'Nour Haddad',
                'email' => 'nour.haddad'.self::EMAIL_DOMAIN,
                'phone' => '+961 78 222 444',
                'enquiry_type' => ContactEnquiryType::PrivacyOrSecurity,
                'subject' => 'Data residency and retention',
                'message' => 'Please confirm where patient records are hosted and how long audit logs are retained. Our compliance review requires written answers.',
                'submitted_at' => $now->copy()->subDays(12)->setTime(10, 0),
            ],
            [
                'name' => 'Rami El Turk',
                'email' => 'rami.elturk'.self::EMAIL_DOMAIN,
                'phone' => '+961 3 999 1212',
                'enquiry_type' => ContactEnquiryType::Feedback,
                'subject' => 'Suggestion for appointment reminders',
                'message' => 'TheraLink has been helpful for our front desk. A optional SMS reminder in addition to WhatsApp would reduce no-shows further.',
                'submitted_at' => $now->copy()->subDays(15)->setTime(13, 30),
            ],
            [
                'name' => 'Sara Mansour',
                'email' => 'sara.mansour'.self::EMAIL_DOMAIN,
                'phone' => '+961 76 404 505',
                'enquiry_type' => ContactEnquiryType::Other,
                'subject' => 'Partnership enquiry',
                'message' => 'We represent a group of clinics and would like to discuss a multi-site rollout. Who is the right contact on your team?',
                'submitted_at' => $now->copy()->subDays(20)->setTime(8, 45),
            ],
        ];

        foreach ($rows as $row) {
            ContactSubmission::query()->create([
                ...$row,
                'enquiry_type' => $row['enquiry_type']->value,
                'ip_address' => '203.0.113.'.random_int(10, 250),
                'user_agent' => 'Mozilla/5.0 (compatible; '.self::SEED_MARKER.'; TheraLink demo)',
            ]);
        }

        $this->command?->info('Seeded '.count($rows).' contact submissions.');
    }

    private function removePreviousSeedBatch(): void
    {
        ContactSubmission::query()
            ->where('email', 'like', '%'.self::EMAIL_DOMAIN)
            ->delete();
    }
}
