<?php

declare(strict_types=1);

use App\Core\Export\ExportBinary;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Contact\DTO\ContactSubmissionData as ContactMessageData;
use App\Domains\Contact\Mail\ContactSubmissionMail;
use App\Domains\PatientPortal\Mail\PatientCaseReportMail;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType;
use App\Domains\PublicIntake\Submissions\Mail\ContactFormReceived;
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
| Mail render contract (R4, Track E)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, E.1, E.2).
|
| Every Mailable and mail notification, sent through the array mailer with fixed
| props, keeps the facts recorded in tests/Fixtures/mail: subject, from,
| reply-to, to/cc/bcc, attachments, the text part, the visible HTML text and
| every link. Recipients are the ones the message itself sets; the caller's
| Mail::to() is the fixed test address.
|
| Report mode: today's Blade (and Laravel markdown) mail must keep matching.
| Track E converts one mail per commit to ReactMailable and unskips the React
| checks (template registered, inlined styles, dir="rtl" on Arabic).
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

const MAIL_CONTRACT_RECIPIENT = 'recipient@theralink.test';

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

    return [
        'booking-request.en' => $booking(BookingRequestMail::class, 'en'),
        'booking-request.ar' => $booking(BookingRequestMail::class, 'ar'),
        'booking-confirmed.en' => $booking(BookingConfirmedMail::class, 'en'),
        'booking-confirmed.ar' => $booking(BookingConfirmedMail::class, 'ar'),
        'booking-cancelled-by-patient.en' => $booking(BookingCancelledByPatientMail::class, 'en'),
        'booking-cancelled-by-patient.ar' => $booking(BookingCancelledByPatientMail::class, 'ar'),
        'contact-submission' => static function (): void {
            Mail::to(MAIL_CONTRACT_RECIPIENT)->send(new ContactSubmissionMail(new ContactMessageData(
                name: 'Lina Saad',
                email: 'lina@example.test',
                message: "I would like to know more about the clinic plan.\nCan you call me?",
            )));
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

beforeEach(function (): void {
    pinFixtureAppUrl();
    config([
        'app.name' => 'TheraLink',
        'mail.default' => 'array',
        'mail.from' => ['address' => 'hello@theralink.test', 'name' => 'TheraLink'],
    ]);
    $this->travelTo('2026-10-15 09:00:00');
});

dataset('mails', fn (): array => array_combine(
    array_keys(mailContractCases()),
    array_map(static fn (string $name): array => [$name], array_keys(mailContractCases())),
));

test('records the mail fixtures', function (string $name): void {
    writeJsonFixture("tests/Fixtures/mail/{$name}.json", mailContractFacts(mailContractSend($name)));
})->with('mails')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('mail keeps the facts of its fixture', function (string $name): void {
    $fixture = readJsonFixture("tests/Fixtures/mail/{$name}.json");

    expect(mailContractFacts(mailContractSend($name)))->toBe($fixture)
        ->and($fixture['subject'])->not->toBe('')
        ->and($fixture['text'] ?? $fixture['html_text'])->not->toBeEmpty();
})->with('mails');

test('every mailable and mail notification has a fixture case', function (): void {
    $root = dirname(__DIR__, 3);
    $classes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/extends (?:React)?Mailable\b|new MailMessage\b/', $source) === 1
            && preg_match('/^(?:final )?class (\w+)/m', $source, $match) === 1) {
            $classes[] = $match[1];
        }
    }
    sort($classes);

    expect($classes)->toBe([
        'AccountLockedNotification',
        'BookingCancelledByPatientMail',
        'BookingConfirmedMail',
        'BookingRequestMail',
        'ContactFormReceived',
        'ContactSubmissionMail',
        'MonthlyNeglectedCasesReportMail',
        'PatientCaseReportMail',
        'ResetPasswordNotification',
    ]);
});

test('mail is rendered by a react email template', function (string $name): void {
    // E.1: the Mailable extends App\Core\Mail\ReactMailable, its template is in
    // renderer/registry/mail.ts, styles are inlined, and Arabic carries dir="rtl".
})->with('mails')->skip('Track E of 8-react-only-frontend-plan.md');
