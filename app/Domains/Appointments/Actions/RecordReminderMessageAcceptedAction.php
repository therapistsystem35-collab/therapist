<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Events\WhatsAppTemplateAccepted;
use App\Domains\Automation\Support\WhatsAppTemplateRenderer;

/**
 * Meta accepted the reminder: store its wamid, the exact parameters sent and the message rendered
 * from them, so the admin sees what the patient got even if the template is edited later.
 */
final class RecordReminderMessageAcceptedAction
{
    public function __construct(
        private readonly IAppointmentReminderMessageRepository $messages,
        private readonly WhatsAppTemplateRenderer $renderer,
    ) {}

    public function execute(WhatsAppTemplateAccepted $event): void
    {
        ReminderMessageLogGuard::attempt('accepted', function () use ($event): void {
            $this->messages->withLockedByCorrelation($event->correlationId, function (AppointmentReminderMessage $message) use ($event): void {
                $template = self::template($event->templateName);
                $rendered = $template !== null ? $this->renderer->render($template, $event->bodyParameters) : null;

                $message->wamid ??= $event->wamid;
                $message->accepted_at ??= $event->acceptedAt;
                $message->language = $event->language;
                $message->body_parameters = $event->bodyParameters;
                $message->rendered_text = $rendered?->body;
                $message->message_frame = $rendered !== null
                    ? ['header' => $rendered->header, 'footer' => $rendered->footer, 'buttons' => $rendered->buttons]
                    : null;
                $message->template_copy_version = $rendered?->version;
                ReminderMessageStatusResolver::refresh($message);
                $this->messages->save($message);

                $this->messages->appendEvent($message, hash('sha256', $event->wamid.'|accepted'), [
                    'type' => ReminderMessageEventType::Accepted,
                    'occurred_at' => $event->acceptedAt,
                    'received_at' => $event->acceptedAt,
                    'detail' => ['attempt' => $message->attempts],
                ]);
            });
        });
    }

    private static function template(string $metaName): ?WhatsAppTemplate
    {
        foreach (WhatsAppTemplate::cases() as $template) {
            if ($template->metaName() === $metaName) {
                return $template;
            }
        }

        return null;
    }
}
