<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use Carbon\CarbonImmutable;

function resolverRow(array $attributes): AppointmentReminderMessage
{
    $row = new AppointmentReminderMessage;
    $row->forceFill(['deferrals' => 0, ...$attributes]);

    return $row;
}

it('works the status out from the timestamps, whatever order they arrived in', function (array $attributes, ReminderMessageStatus $expected): void {
    expect(ReminderMessageStatusResolver::resolve(resolverRow($attributes)))->toBe($expected);
})->with([
    'queued' => [['queued_at' => '2026-11-04 10:00:00'], ReminderMessageStatus::Queued],
    'delayed' => [['queued_at' => '2026-11-04 10:00:00', 'deferrals' => 2], ReminderMessageStatus::Delayed],
    'rejected' => [['rejected_at' => '2026-11-04 10:00:01'], ReminderMessageStatus::Rejected],
    'rejected then accepted on retry' => [['rejected_at' => '2026-11-04 10:00:01', 'accepted_at' => '2026-11-04 10:01:01'], ReminderMessageStatus::Sent],
    'not sent' => [['closed_at' => '2026-11-04 10:00:01', 'closed_reason' => 'opted_out'], ReminderMessageStatus::NotSent],
    'accepted' => [['accepted_at' => '2026-11-04 10:00:01'], ReminderMessageStatus::Sent],
    'delivered' => [['accepted_at' => '2026-11-04 10:00:01', 'delivered_at' => '2026-11-04 10:00:09'], ReminderMessageStatus::Delivered],
    'read without delivered' => [['accepted_at' => '2026-11-04 10:00:01', 'read_at' => '2026-11-04 10:10:00'], ReminderMessageStatus::Read],
    'failed after read' => [['accepted_at' => '2026-11-04 10:00:01', 'read_at' => '2026-11-04 10:10:00', 'failed_at' => '2026-11-04 10:20:00'], ReminderMessageStatus::Failed],
    'delivered after failed' => [['accepted_at' => '2026-11-04 10:00:01', 'failed_at' => '2026-11-04 10:00:05', 'delivered_at' => '2026-11-04 10:00:09'], ReminderMessageStatus::Failed],
]);

it('takes the newest timestamp as the last update', function (): void {
    $row = resolverRow(['queued_at' => '2026-11-04 10:00:00', 'read_at' => '2026-11-04 10:10:00', 'delivered_at' => '2026-11-04 10:12:00']);

    ReminderMessageStatusResolver::refresh($row);

    expect($row->status)->toBe(ReminderMessageStatus::Read)
        ->and($row->last_status_at->equalTo(CarbonImmutable::parse('2026-11-04 10:12:00')))->toBeTrue();
});
