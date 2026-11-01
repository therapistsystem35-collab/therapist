<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Automation\Channels\GuardedMessageChannel;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\ActivationWhatsAppVariables;
use App\Domains\Automation\Support\UnicodeIsolate;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\Services\TherapistLocationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Test helper: sends one approved Meta template with sample values to a phone, so a developer can
 * see the real message. Goes through the Meta channel whatever WHATSAPP_PROVIDER says, and through
 * the shared send budget: a deferred send is printed with its reason and never queued. Button codes
 * are random and stored nowhere, so map and contact buttons open the 404 page.
 *
 * Local and testing send to any number. Every other environment (staging, production) sends only
 * to a number listed in WHATSAPP_TEST_PHONES, which is empty by default.
 *
 * --local-links sends nothing. It prints each button URL as approved, and the same URL on this
 * app's APP_URL, with suffixes built the way real messages build them: link codes stored for a
 * real appointment, and a fresh activation token for that appointment's patient. Those are writes
 * on real patients' data, so it runs in local and testing only.
 */
final class WhatsAppTestTemplateCommand extends Command
{
    protected $signature = 'whatsapp:test-template
                            {template : Approved Meta template name, for example appointment_reminder}
                            {phone? : The WhatsApp number to send to (E.164, or a Lebanese local number)}
                            {--local-links : Send nothing; print each button URL with real codes, approved and on APP_URL}
                            {--appointment= : Appointment id for --local-links (default: the next one of the right type with live links)}';

    protected $description = 'Send one approved Meta WhatsApp template with sample values (staging and production: WHATSAPP_TEST_PHONES only)';

    /** Short names accepted next to the exact approved names. */
    private const array ALIASES = [
        'subscription_expiry' => WhatsAppTemplate::SubscriptionExpiry,
    ];

    public function handle(
        MetaWhatsAppChannel $channel,
        WhatsAppRecipientNumber $recipientNumber,
        WhatsAppSendBudget $budget,
        WhatsAppRecipientHash $recipientHash,
    ): int {
        $openEnvironment = app()->environment('local', 'testing');

        $name = trim((string) $this->argument('template'));
        $template = self::ALIASES[$name] ?? $this->templateNamed($name);

        if ($template === null) {
            $this->error("Unknown template \"{$name}\". Approved templates:");

            foreach (WhatsAppTemplate::cases() as $case) {
                $this->line('  '.$case->metaName());
            }

            return self::FAILURE;
        }

        if ((bool) $this->option('local-links')) {
            if (! $openEnvironment) {
                $this->error('--local-links stores link codes and an activation token for real patients, so it runs in local and testing only.');

                return self::FAILURE;
            }

            return $this->printLinks($template);
        }

        if (trim((string) $this->argument('phone')) === '') {
            $this->error('Pass the phone number to send to.');

            return self::FAILURE;
        }

        $phone = $recipientNumber->toE164((string) $this->argument('phone'));

        if ($phone === null) {
            $this->error('Phone refused: it is not a valid international number.');

            return self::FAILURE;
        }

        if (! $openEnvironment && ! in_array($phone, $this->testPhones($recipientNumber), true)) {
            $this->error('Phone refused: in '.app()->environment().' whatsapp:test-template only sends to a number in WHATSAPP_TEST_PHONES.');

            return self::FAILURE;
        }

        try {
            // Through the shared send budget like every other send. Never queued from here.
            (new GuardedMessageChannel($channel, $budget, $recipientHash))
                ->send(new MessageData(to: $phone, body: '', template: $this->sample($template)));
        } catch (WhatsAppSendDeferred $e) {
            $this->error('Deferred: '.$e->reason->value.($e->retryAfterSeconds > 0 ? ', retry in '.$e->retryAfterSeconds.'s' : ', Meta throttled the sender; retry later').'. Nothing was queued.');

            return self::FAILURE;
        } catch (MessageDeliveryException $e) {
            // Already redacted by the channel: no parameter, phone or token in it.
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Sent '.$template->metaName().' to ******'.substr($phone, -3).'.');

        return self::SUCCESS;
    }

    /**
     * WHATSAPP_TEST_PHONES as E.164 numbers. An entry that is not a valid number is dropped.
     *
     * @return list<string>
     */
    private function testPhones(WhatsAppRecipientNumber $recipientNumber): array
    {
        $phones = array_map(
            $recipientNumber->toE164(...),
            explode(',', (string) config('services.whatsapp_test_phones')),
        );

        return array_values(array_filter($phones, static fn (?string $phone): bool => $phone !== null));
    }

    private function templateNamed(string $name): ?WhatsAppTemplate
    {
        foreach (WhatsAppTemplate::cases() as $case) {
            if ($case->metaName() === $name) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Sample values in the order and count each approved template expects.
     */
    private function sample(WhatsAppTemplate $template): WhatsAppTemplateMessage
    {
        $at = CarbonImmutable::now()->addDay()->setTime(14, 30);
        $english = ['Rana Haddad', $at->format('M j, Y'), $at->format('g:i A'), 'Maya Khoury'];
        $arabic = ['Rana Haddad', LevantineArabicDate::date($at), LevantineArabicDate::time($at), 'Maya Khoury'];
        // Starts with digits and a plus sign: the values that showed the right to left bug.
        $address = '123 Hamra Street, Beirut';
        $phone = '+961 70 111 111';
        // The Arabic half isolated, as AppointmentWhatsAppMessageBuilder sends it.
        $isolated = static fn (array $values): array => array_map(UnicodeIsolate::wrap(...), $values);

        return match ($template) {
            WhatsAppTemplate::AppointmentReminder, WhatsAppTemplate::BookingConfirmed => new WhatsAppTemplateMessage(
                $template,
                WhatsAppTemplate::LANGUAGE,
                [...$english, $address, $phone, ...$isolated([...$arabic, $address, $phone])],
                [0 => self::sampleCode(), 1 => self::sampleCode()],
            ),
            WhatsAppTemplate::AppointmentReminderPrivate => new WhatsAppTemplateMessage(
                $template,
                WhatsAppTemplate::LANGUAGE,
                [...$english, $phone, ...$isolated([...$arabic, $phone])],
                [0 => self::sampleCode()],
            ),
            WhatsAppTemplate::SubscriptionExpiry => new WhatsAppTemplateMessage($template, WhatsAppTemplate::LANGUAGE, ['Maya Khoury', 'Maya Khoury']),
            WhatsAppTemplate::LoginReady => new WhatsAppTemplateMessage($template, buttonParameters: [0 => 'login']),
            WhatsAppTemplate::AccountLocked => new WhatsAppTemplateMessage($template),
            WhatsAppTemplate::AccountActivation => new WhatsAppTemplateMessage($template, buttonParameters: [0 => 'sample-activation-token']),
            WhatsAppTemplate::VerificationCode => WhatsAppTemplateMessage::verificationCode('123456'),
        };
    }

    private function printLinks(WhatsAppTemplate $template): int
    {
        if ($template === WhatsAppTemplate::VerificationCode) {
            $this->line('verification_code has a copy code button only: it copies the code and opens no page.');

            return self::SUCCESS;
        }

        $suffixes = $this->realButtonParameters($template);

        if ($suffixes === null) {
            return self::FAILURE;
        }

        $localHost = rtrim((string) config('app.url'), '/');

        foreach ($template->buttonUrls() as $index => $pattern) {
            $approved = str_replace('{{1}}', $suffixes[$index] ?? '', $pattern);

            $this->line("button {$index}");
            $this->line('  live:  '.$approved);
            $this->line('  local: '.$localHost.substr($approved, strlen(WhatsAppTemplate::BUTTON_HOST)));
        }

        return self::SUCCESS;
    }

    /**
     * The button parameters a real send would carry. Appointment codes are stored (as a real
     * reminder stores them) and the activation token is a new live one, so the links resolve.
     *
     * @return array<int, string>|null null after printing why there is nothing to build from
     */
    private function realButtonParameters(WhatsAppTemplate $template): ?array
    {
        return match ($template) {
            WhatsAppTemplate::AppointmentReminder,
            WhatsAppTemplate::AppointmentReminderPrivate,
            WhatsAppTemplate::BookingConfirmed => $this->appointmentButtonParameters($template),
            WhatsAppTemplate::AccountActivation => $this->activationButtonParameters(),
            WhatsAppTemplate::LoginReady => [0 => SendLoginReadyMessageAction::META_LOGIN_PATH],
            default => [],
        };
    }

    /**
     * @return array<int, string>|null
     */
    private function appointmentButtonParameters(WhatsAppTemplate $template): ?array
    {
        $private = $template === WhatsAppTemplate::AppointmentReminderPrivate;
        $appointment = $this->testAppointment($private ? AppointmentLocationType::Private : AppointmentLocationType::Clinic);

        if ($appointment === null) {
            return null;
        }

        // Same location the reminder service picks: the booked clinic, else the therapist's default.
        $location = $appointment->therapistLocation
            ?? ($appointment->therapist !== null
                ? app(TherapistLocationService::class)->defaultLocationForTherapistUser($appointment->therapist)
                : null);

        $buttons = app(AppointmentWhatsAppMessageBuilder::class)
            ->build($appointment, $location, 'Test', $template)
            ->meta
            ->buttonParameters;

        $this->line(sprintf(
            'Appointment #%d (%s, %s), location #%s',
            $appointment->id,
            $appointment->location_type?->value ?? '?',
            $appointment->date?->toDateString() ?? 'no date',
            $location?->id ?? 'none',
        ));

        $contactCode = $buttons[$private ? 0 : 1] ?? '';

        if (app(AppointmentLinkCodeService::class)->resolve($contactCode, AppointmentLinkPurpose::Contact) === null) {
            $this->warn('Its link codes have expired, so these URLs open the 404 page. Pass a newer --appointment.');
        }

        return $buttons;
    }

    /**
     * @return array<int, string>|null
     */
    private function activationButtonParameters(): ?array
    {
        $appointment = $this->testAppointment(null);
        $user = $appointment?->patient?->user;

        if ($user === null) {
            $this->error('No appointment with a patient account to issue an activation token for. Pass --appointment.');

            return null;
        }

        $token = app(AccountActivationService::class)->issueActivationLinkData($user)->token;
        $this->line("New activation token for the patient of appointment #{$appointment->id}.");

        return ActivationWhatsAppVariables::metaMessage($token)->buttonParameters;
    }

    /**
     * --appointment when given. Otherwise the earliest appointment of that type whose link codes
     * still live, falling back to the latest one.
     */
    private function testAppointment(?AppointmentLocationType $type): ?AppointmentSchedule
    {
        $id = $this->option('appointment');

        if ($id !== null) {
            $appointment = AppointmentSchedule::query()->find((int) $id);

            if ($appointment === null) {
                $this->error("Appointment #{$id} not found.");
            }

            return $appointment;
        }

        $query = AppointmentSchedule::query()
            ->whereHas('patient', fn ($patient) => $patient->whereNotNull('user_id'))
            ->when($type !== null, fn ($q) => $q->where('location_type', $type));
        $linksLiveFrom = CarbonImmutable::today()->subDays((int) config('appointment_links.days_after_appointment'));

        $appointment = (clone $query)->whereDate('date', '>=', $linksLiveFrom)->orderBy('date')->first()
            ?? $query->orderByDesc('date')->first();

        if ($appointment === null) {
            $this->error('No '.($type?->value ?? '').' appointment with a patient account found. Pass --appointment.');
        }

        return $appointment;
    }

    /** The shape of a real map or contact code (22 URL safe characters), pointing nowhere. */
    private static function sampleCode(): string
    {
        return substr(strtr(base64_encode(random_bytes(17)), '+/', '-_'), 0, 22);
    }
}
