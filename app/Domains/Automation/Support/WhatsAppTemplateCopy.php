<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * The approved text of the appointment reminder templates, verbatim from WhatsApp Manager
 * (GET /{waba}/message_templates, 2026-11-04). Used to store each reminder exactly as the patient
 * got it. A template edited in Manager must be copied here too: `whatsapp:check-templates` compares
 * this copy with Graph and fails when they differ. Other templates have no copy: their messages are
 * not rendered.
 */
final class WhatsAppTemplateCopy
{
    private const string HEADER = 'Appointment Reminder · تذكير بالموعد';

    private const string FOOTER = 'Automated message · رسالة تلقائية';

    private const string BODY_CLINIC = "Hello *{{1}}*, this is a reminder that you have an appointment on *{{2}}* at *{{3}}* with *{{4}}*.\n\n"
        ."📍 Location: *{{5}}*\n\n"
        ."Please arrive on time.\nFor questions or rescheduling, contact your therapist directly at *{{6}}*.\n\n"
        ."━━━━━━━━━━\n\n"
        ."مرحباً *{{7}}*، نذكّرك بموعدك يوم *{{8}}* الساعة *{{9}}* مع *{{10}}*.\n\n"
        ."📍 المكان: *{{11}}*\n\n"
        ."يرجى الحضور في الموعد المحدد.\nللاستفسار أو تغيير الموعد، يرجى التواصل مباشرة مع المعالج على *{{12}}*.\n\n"
        ."شكراً لكم،\nفريق TheraLink";

    private const string BODY_PRIVATE = "Hello *{{1}}*, this is a reminder that you have an appointment on *{{2}}* at *{{3}}* with *{{4}}*.\n\n"
        ."Please be ready on time.\nFor questions or rescheduling, contact your therapist directly at *{{5}}*.\n\n"
        ."━━━━━━━━━━\n\n"
        ."مرحباً *{{6}}*، نذكّرك بموعدك يوم *{{7}}* الساعة *{{8}}* مع *{{9}}*.\n\n"
        ."يرجى الاستعداد في الموعد المحدد.\nللاستفسار أو تغيير الموعد، يرجى التواصل مباشرة مع المعالج على *{{10}}*.\n\n"
        ."شكراً لكم،\nفريق TheraLink";

    private const string BUTTON_MAP = 'Map · الخريطة';

    private const string BUTTON_THERAPIST = 'Therapist · المعالج';

    /**
     * @return array{header: string, body: string, footer: string, buttons: list<string>}|null
     */
    public static function for(WhatsAppTemplate $template): ?array
    {
        return match ($template) {
            WhatsAppTemplate::AppointmentReminder => [
                'header' => self::HEADER,
                'body' => self::BODY_CLINIC,
                'footer' => self::FOOTER,
                'buttons' => [self::BUTTON_MAP, self::BUTTON_THERAPIST],
            ],
            WhatsAppTemplate::AppointmentReminderPrivate => [
                'header' => self::HEADER,
                'body' => self::BODY_PRIVATE,
                'footer' => self::FOOTER,
                'buttons' => [self::BUTTON_THERAPIST],
            ],
            default => null,
        };
    }

    public static function forMetaName(string $metaName): ?array
    {
        foreach (WhatsAppTemplate::cases() as $template) {
            if ($template->metaName() === $metaName) {
                return self::for($template);
            }
        }

        return null;
    }

    /** sha256 of the copy, stored with each rendered message so a later template edit is visible. */
    public static function version(WhatsAppTemplate $template): ?string
    {
        $copy = self::for($template);

        return $copy !== null ? hash('sha256', (string) json_encode($copy, JSON_UNESCAPED_UNICODE)) : null;
    }
}
