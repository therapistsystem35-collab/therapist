<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Automation\DTO\WhatsAppTemplateMessage;

/**
 * One appointment WhatsApp message: the Meta template with its Arabic half and button codes.
 */
final readonly class AppointmentWhatsAppMessage
{
    public const string SLOT_NAME = 'name';

    public const string SLOT_DATE = 'date';

    public const string SLOT_TIME = 'time';

    public const string SLOT_THERAPIST = 'therapist';

    public const string SLOT_LOCATION = 'location';

    public const string SLOT_PHONE = 'phone';

    /**
     * @param  list<string>  $metaSlots  what each Meta body parameter holds, in order (for audit redaction)
     */
    public function __construct(
        public WhatsAppTemplateMessage $meta,
        public array $metaSlots,
    ) {}
}
