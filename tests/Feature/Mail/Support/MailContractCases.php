<?php

declare(strict_types=1);

use App\Core\Export\ExportBinary;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingChangedByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingProposalNotSentMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\PatientPortal\Mail\PatientCaseReportMail;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
use App\Domains\Subscriptions\Mail\SubscriptionReceiptMail;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\AccountLockedNotification;
use App\Notifications\Auth\ResetPasswordNotification;
use Carbon\CarbonImmutable;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/*
|--------------------------------------------------------------------------
| Mail contract cases (R4, Track E)
|--------------------------------------------------------------------------
|
| Every Mailable and mail notification, sent with fixed props, and the facts
| kept in tests/Fixtures/mail. Shared by MailRenderContractTest (FakeRenderer)
| and MailRendererContractTest (the real renderer, `renderer` group).
|
| A mail converted to React Email also has tests/Fixtures/mail/props/{case}.json:
| the template, locale and props it sends to the renderer.
|
*/

require_once dirname(__DIR__, 3).'/Support/SeoFacts.php';

if (! defined('MAIL_CONTRACT_RECIPIENT')) {
    define('MAIL_CONTRACT_RECIPIENT', 'recipient@theralink.test');
}

if (! function_exists('mailContractCases')) {
    /**
     * @return array<string, Closure(): void>
     */
    function mailContractCases(): array
    {
        $booking = static fn (string $class, string $locale): Closure => static function () use ($class, $locale): void {
            Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new $class(
                therapistName: 'Rana Khoury',
                patientName: 'Rami Haddad',
                dateLabel: $locale === 'ar' ? 'الأربعاء 4 تشرين الثاني' : 'Wednesday 4 November',
                timeLabel: '10:00',
                durationMin: 45,
                locationName: 'Hamra Clinic',
                returning: $locale === 'ar',
                buttonUrl: url('/physio/appointments'),
                locale: $locale,
            ));
        };

        $receipt = static fn (string $locale): Closure => static function () use ($locale): void {
            $therapist = User::factory()->therapist()->create(['first_name' => 'Rana', 'last_name' => 'Khoury']);
            $subscription = Subscription::factory()->create([
                'therapist_id' => $therapist->id,
                'duration' => 1,
                'plan_json' => ['name' => 'Starter'],
            ]);
            $payment = Payment::factory()->create([
                'subscription_id' => $subscription->id,
                'amount' => 20,
                'currency' => 'USD',
                'invoice_number' => 'INV-2026-000042',
                'transaction_id' => 'tl_example',
                'paid_at' => '2026-10-15 09:00:00',
            ]);
            Mail::to(MAIL_CONTRACT_RECIPIENT)->sendNow(new SubscriptionReceiptMail((int) $payment->id, $locale));
        };

        return [
            'subscription-receipt.en' => $receipt('en'),
            'subscription-receipt.ar' => $receipt('ar'),
            'booking-request.en' => $booking(BookingRequestMail::class, 'en'),
            'booking-request.ar' => $booking(BookingRequestMail::class, 'ar'),
            'booking-confirmed.en' => $booking(BookingConfirmedMail::class, 'en'),
            'booking-confirmed.ar' => $booking(BookingConfirmedMail::class, 'ar'),
            'booking-cancelled-by-patient.en' => $booking(BookingCancelledByPatientMail::class, 'en'),
            'booking-cancelled-by-patient.ar' => $booking(BookingCancelledByPatientMail::class, 'ar'),
            'booking-changed-by-patient.en' => $booking(BookingChangedByPatientMail::class, 'en'),
            'booking-changed-by-patient.ar' => $booking(BookingChangedByPatientMail::class, 'ar'),
            'booking-proposal-not-sent.en' => static function (): void {
                Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new BookingProposalNotSentMail(
                    __('booking_mail.proposal_not_sent.subject', ['patient' => 'Rami Haddad', 'date' => 'Wednesday 4 November', 'time' => '10:00'], 'en'),
                    __('booking_mail.proposal_not_sent.line', ['patient' => 'Rami Haddad', 'date' => 'Wednesday 4 November', 'time' => '10:00', 'location' => 'Hamra Clinic'], 'en'),
                    __('booking_mail.proposal_not_sent.button', [], 'en'),
                    url('/physio/appointments?booking_requests=1'),
                    'en',
                ));
            },
            'booking-proposal-not-sent.ar' => static function (): void {
                Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new BookingProposalNotSentMail(
                    __('booking_mail.proposal_not_sent.subject', ['patient' => 'Rami Haddad', 'date' => 'الأربعاء 4 تشرين الثاني', 'time' => '10:00'], 'ar'),
                    __('booking_mail.proposal_not_sent.line', ['patient' => 'Rami Haddad', 'date' => 'الأربعاء 4 تشرين الثاني', 'time' => '10:00', 'location' => 'Hamra Clinic'], 'ar'),
                    __('booking_mail.proposal_not_sent.button', [], 'ar'),
                    url('/physio/appointments?booking_requests=1'),
                    'ar',
                ));
            },
            'contact-form-received' => static function (): void {
                Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new ContactFormReceived(new ContactSubmissionData(
                    name: 'Lina Saad',
                    email: 'lina@example.test',
                    phone: '+96171123456',
                    enquiryType: ContactEnquiryType::PlansAndPricing,
                    subject: 'Clinic plan',
                    message: "I would like to know more about the clinic plan.\nCan you call me?",
                    submittedAt: CarbonImmutable::parse('2026-10-15 09:00:00'),
                    ipAddress: '203.0.113.7',
                    userAgent: 'Mozilla/5.0 (fixture)',
                )));
            },
            'patient-case-report' => static function (): void {
                Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new PatientCaseReportMail(
                    recipientName: 'Rami Haddad',
                    patientName: 'Rami Haddad',
                    pdfData: '%PDF-1.4 fixture',
                    filename: 'case-report.pdf',
                ));
            },
            'monthly-neglected-cases-report' => static function (): void {
                Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new MonthlyNeglectedCasesReportMail(
                    therapistName: 'Rana Khoury',
                    reportMonth: CarbonImmutable::parse('2026-09-01'),
                    caseCount: 3,
                    report: new ExportBinary('%PDF-1.4 fixture', 'neglected-cases-2026-09.pdf', 'application/pdf'),
                ));
            },
            'reset-password-notification' => static function (): void {
                Notification::route('mail', MAIL_CONTRACT_RECIPIENT)->notify(new ResetPasswordNotification('482913'));
            },
            'account-locked-notification' => static function (): void {
                Notification::route('mail', MAIL_CONTRACT_RECIPIENT)->notify(new AccountLockedNotification);
            },
        ];
    }

    /** The Mailable a case sends (a notification sends the Mailable its toMail() returns). */
    function mailContractClass(string $name): string
    {
        return match (explode('.', $name)[0]) {
            'booking-request' => BookingRequestMail::class,
            'booking-confirmed' => BookingConfirmedMail::class,
            'booking-cancelled-by-patient' => BookingCancelledByPatientMail::class,
            'booking-changed-by-patient' => BookingChangedByPatientMail::class,
            'booking-proposal-not-sent' => BookingProposalNotSentMail::class,
            'contact-form-received' => ContactFormReceived::class,
            'subscription-receipt' => SubscriptionReceiptMail::class,
            'patient-case-report' => PatientCaseReportMail::class,
            'monthly-neglected-cases-report' => MonthlyNeglectedCasesReportMail::class,
            'reset-password-notification' => 'App\Notifications\Auth\Mail\ResetPasswordCodeMail',
            'account-locked-notification' => 'App\Notifications\Auth\Mail\AccountLockedMail',
        };
    }

    /** The same app URL, app name, mailer, sender and clock for every case. */
    function mailContractSetUp(): void
    {
        pinFixtureAppUrl();
        config([
            'app.name' => 'TheraLink',
            'mail.default' => 'array',
            'mail.from' => ['address' => 'hello@theralink.test', 'name' => 'TheraLink'],
        ]);
        test()->travelTo('2026-10-15 09:00:00');
    }

    /**
     * Sends one case through the array mailer and returns the message it produced.
     */
    function mailContractSend(string $name): Email
    {
        $transport = app('mailer')->getSymfonyTransport();
        $transport->flush();

        mailContractCases()[$name]();

        $messages = $transport->messages();
        expect($messages)->toHaveCount(1, "{$name} should send exactly one message");

        /** @var SentMessage $sent */
        $sent = $messages->first();

        /** @var Email */
        return $sent->getOriginalMessage();
    }

    /**
     * What the case's last send asked the FakeRenderer to render as mail, or null for a Blade mail.
     *
     * @return array{template: string, locale: string, props: array<string, mixed>}|null
     */
    function mailContractRenderCall(): ?array
    {
        $renderer = app(IRenderer::class);
        if (! $renderer instanceof FakeRenderer) {
            return null;
        }

        $calls = array_values(array_filter($renderer->rendered(), static fn (array $call): bool => $call['kind'] === 'mail'));
        if ($calls === []) {
            return null;
        }

        $call = end($calls);

        return ['template' => $call['template'], 'locale' => $call['locale'], 'props' => $call['props']];
    }

    function mailContractPropsFixture(string $name): string
    {
        return "tests/Fixtures/mail/props/{$name}.json";
    }

    /** A case is converted once its props fixture exists (recorded with the React Mailable). */
    function mailContractIsReact(string $name): bool
    {
        return is_file(fixturePath(mailContractPropsFixture($name)));
    }

    /**
     * @param  list<Address>  $addresses
     * @return list<string>
     */
    function mailContractAddresses(array $addresses): array
    {
        return array_map(static fn (Address $address): string => $address->toString(), $addresses);
    }

    /**
     * @return array<string, mixed>
     */
    function mailContractFacts(Email $email): array
    {
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        $links = [];
        if (is_string($html)) {
            foreach (seoDocument($html)->querySelectorAll('a[href]') as $anchor) {
                $links[] = (string) $anchor->getAttribute('href');
            }
        }

        return [
            'subject' => $email->getSubject(),
            'from' => mailContractAddresses($email->getFrom()),
            'reply_to' => mailContractAddresses($email->getReplyTo()),
            'to' => mailContractAddresses($email->getTo()),
            'cc' => mailContractAddresses($email->getCc()),
            'bcc' => mailContractAddresses($email->getBcc()),
            'attachments' => array_map(
                static fn ($part): string => $part->getFilename().' ('.$part->getMediaType().'/'.$part->getMediaSubtype().')',
                $email->getAttachments(),
            ),
            'text' => is_string($text) ? trim((string) preg_replace('/[ \t]+$/m', '', str_replace("\r\n", "\n", $text))) : null,
            'html_text' => is_string($html) ? seoBodyText($html) : null,
            'links' => $links,
        ];
    }

    /**
     * The facts that do not depend on who renders the body.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    function mailContractEnvelopeFacts(array $facts): array
    {
        return array_intersect_key($facts, array_flip(['subject', 'from', 'reply_to', 'to', 'cc', 'bcc', 'attachments']));
    }

    /**
     * Text compared by content only: case, all whitespace (line breaks included), markdown `**` and `#`,
     * and the separators `:` `,` `،` are ignored (a label and its value may sit in two table cells, and
     * a Blade directive could eat the line break before the next label). Entities are decoded: the Blade
     * text parts escaped `'` as `&#039;`.
     */
    function mailContractComparable(string $text): string
    {
        $text = str_replace(['**', ':', ',', '،'], '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = (string) preg_replace('/^\s*#+\s+/mu', '', $text);

        return mb_strtolower((string) preg_replace('/\s+/u', '', $text));
    }

    /**
     * For a mail that had no text part: the words of its old visible HTML text that the new text part
     * lacks, read in order (each word must come after the one before it).
     *
     * @return list<string>
     */
    function mailContractMissingWords(string $oldHtmlText, string $new): array
    {
        $plain = static fn (string $text): string => mb_strtolower(str_replace(['**', ':', ',', '،'], ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $haystack = $plain($new);
        $offset = 0;
        $missing = [];

        foreach (preg_split('/\s+/u', trim($plain($oldHtmlText))) ?: [] as $word) {
            if ($word === '') {
                continue;
            }

            $at = mb_strpos($haystack, $word, $offset);
            if ($at === false) {
                $missing[] = $word;

                continue;
            }

            $offset = $at + mb_strlen($word);
        }

        return $missing;
    }

    /**
     * The lines of the old text part the new one lost.
     *
     * @return list<string>
     */
    function mailContractMissingLines(string $old, string $new): array
    {
        $haystack = mailContractComparable($new);
        $missing = [];

        foreach (preg_split('/\R/u', $old) ?: [] as $line) {
            $needle = mailContractComparable($line);
            if ($needle !== '' && ! str_contains($haystack, $needle)) {
                $missing[] = $line;
            }
        }

        return $missing;
    }
}
