<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use App\Core\Audit\Support\SystemActivityDetailsPayload;
use App\Core\Support\EncryptedId;
use Carbon\Carbon;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One audit log entry. `time_*` are null when the event time was not recorded. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ActivityRowData extends Data
{
    /**
     * @param  list<ActivityDetailData>  $details
     * @param  list<ActivityChangeData>  $changes
     */
    public function __construct(
        public string $id,
        /** Y-m-d H:i, or - */
        public string $timestamp,
        public string $actor,
        public string $actorRole,
        public string $action,
        public string $actionLabel,
        public string $description,
        public string $about,
        public string $category,
        public string $entityType,
        /** The entity's database id, as stored in the log. */
        public string $entityId,
        public ?string $entityUrl,
        #[DataCollectionOf(ActivityDetailData::class)]
        public array $details,
        #[DataCollectionOf(ActivityChangeData::class)]
        public array $changes,
        public ?string $timeAgo,
        public ?string $timeExact,
        public ?string $timeIso,
    ) {}

    /** @param  array<string, mixed>  $row  SystemActivityAdminService row */
    public static function forRow(array $row): self
    {
        $payload = SystemActivityDetailsPayload::fromPresentedRow($row);
        $timestamp = $payload['timestamp'];
        $eventTime = $timestamp !== '-' && $timestamp !== ''
            ? Carbon::createFromFormat('!Y-m-d H:i', $timestamp, (string) config('app.timezone'))
            : false;
        $eventTime = $eventTime instanceof Carbon ? $eventTime : null;

        return new self(
            id: EncryptedId::encode((int) ($row['id'] ?? 0)),
            timestamp: $timestamp,
            actor: $payload['actor'],
            actorRole: $payload['actor_role'],
            action: $payload['action'],
            actionLabel: $payload['action_label'],
            description: $payload['description'],
            about: $payload['about'],
            category: $payload['category'],
            entityType: $payload['entity_type'],
            entityId: $payload['entity_id'],
            entityUrl: $payload['entity_url'],
            details: ActivityDetailData::collect($payload['details']),
            changes: ActivityChangeData::collect($payload['changes']),
            timeAgo: $eventTime?->diffForHumans(),
            timeExact: $eventTime?->format('M j, g:i A'),
            timeIso: $eventTime?->toIso8601String(),
        );
    }
}
