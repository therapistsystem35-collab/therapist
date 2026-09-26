<?php

declare(strict_types=1);

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('determines unread status accurately', function (): void {
    $unreadByDefault = new Notification(['status' => 'unread', 'read_at' => null]);
    expect(NotificationPresenter::isUnread($unreadByDefault))->toBeTrue();

    $nullStatusUnread = new Notification(['status' => null, 'read_at' => null]);
    expect(NotificationPresenter::isUnread($nullStatusUnread))->toBeTrue();

    $readStatus = new Notification(['status' => 'read', 'read_at' => null]);
    expect(NotificationPresenter::isUnread($readStatus))->toBeFalse();

    $readWithTimestamp = new Notification(['status' => 'unread', 'read_at' => Carbon::now()]);
    expect(NotificationPresenter::isUnread($readWithTimestamp))->toBeFalse();
});

it('formats notification body correctly with fallback to message', function (): void {
    $withBody = new Notification(['body' => '  Detailed body text.  ', 'message' => 'Short message']);
    expect(NotificationPresenter::body($withBody))->toBe('Detailed body text.');

    $withMessageOnly = new Notification(['body' => null, 'message' => '  Fallback message  ']);
    expect(NotificationPresenter::body($withMessageOnly))->toBe('Fallback message');

    $empty = new Notification(['body' => null, 'message' => null]);
    expect(NotificationPresenter::body($empty))->toBe('');
});

it('formats type label using enums and fallbacks', function (): void {
    $systemType = new Notification(['type' => SystemNotificationType::BACKUP_FAILED->value]);
    expect(NotificationPresenter::typeLabel($systemType))->toBe(SystemNotificationType::BACKUP_FAILED->label());

    $customType = new Notification(['type' => 'custom_system_alert']);
    expect(NotificationPresenter::typeLabel($customType))->toBe('Custom System Alert');
});

it('resolves sender name for system notifications and user senders', function (): void {
    $securityNotification = new Notification(['type' => 'security']);
    expect(NotificationPresenter::senderName($securityNotification))->toBe('TheraLink');

    $storageNotification = new Notification(['type' => SystemNotificationType::STORAGE_80->value]);
    expect(NotificationPresenter::senderName($storageNotification))->toBe('TheraLink');

    $clinicalNotification = new Notification(['type' => ClinicalNotificationType::CASE_OPENED->value]);
    expect(NotificationPresenter::senderName($clinicalNotification))->toBe('TheraLink');

    $fromUser = new User(['first_name' => 'Alice', 'last_name' => 'Smith']);
    $userNotification = new Notification(['type' => 'direct_message']);
    $userNotification->setRelation('fromUser', $fromUser);
    expect(NotificationPresenter::senderName($userNotification))->toBe('Alice Smith');

    $noSenderNotification = new Notification(['type' => 'general_announcement']);
    $noSenderNotification->setRelation('fromUser', null);
    expect(NotificationPresenter::senderName($noSenderNotification))->toBe('General Announcement');
});

it('categorizes notifications into System or Activity', function (): void {
    $security = new Notification(['type' => 'security']);
    expect(NotificationPresenter::category($security))->toBe('System');

    $system = new Notification(['type' => SystemNotificationType::EXPORT_READY->value]);
    expect(NotificationPresenter::category($system))->toBe('System');

    $activity = new Notification(['type' => 'custom_activity_event']);
    expect(NotificationPresenter::category($activity))->toBe('Activity');
});

it('resolves recipient user id accurately', function (): void {
    $withUserId = new Notification(['user_id' => 42, 'to_user_id' => 99]);
    expect(NotificationPresenter::recipientUserId($withUserId))->toBe(42);

    $withToUserId = new Notification(['user_id' => null, 'to_user_id' => 99]);
    expect(NotificationPresenter::recipientUserId($withToUserId))->toBe(99);
});
