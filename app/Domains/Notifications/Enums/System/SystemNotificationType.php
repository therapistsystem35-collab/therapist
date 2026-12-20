<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums\System;

use App\Domains\Notifications\Enums\NotificationType;

enum SystemNotificationType: string implements NotificationType
{
    case STORAGE_80 = 'storage_80';
    case STORAGE_95 = 'storage_95';
    case STORAGE_FULL = 'storage_full';
    case PATIENT_LIMIT_REACHED = 'patient_limit_reached';
    case SUB_EXPIRY_7D = 'subscription_expiry_7d';
    case SUB_EXPIRY_1D = 'subscription_expiry_1d';
    case SUB_EXPIRED = 'subscription_expired';
    case SUB_RENEWAL_GRACE = 'subscription_renewal_grace';
    case ACCOUNT_SUSPENDED = 'account_suspended';
    case ACCOUNT_REACTIVATED = 'account_reactivated';
    case THERAPIST_CREATION_POST_COMMIT_FAILED = 'therapist_creation_post_commit_failed';
    case THERAPIST_ACTIVATION_MESSAGE_FAILED = 'therapist_activation_message_failed';
    case ADDON_EXPIRY_1D = 'addon_expiry_1d';
    case REFERRAL_GIFT_GRANTED = 'referral_gift_granted';
    case EXPORT_READY = 'export_ready';
    case EXPORT_FAILED = 'export_failed';
    case BACKUP_FAILED = 'backup_failed';
    case EXERCISE_LIBRARY_IMPORT_FINISHED = 'exercise_library_import_finished';
    case EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED = 'exercise_library_images_backfill_finished';
    case WHATSAPP_RECIPIENTS_80 = 'whatsapp_recipients_80';
    case WHATSAPP_RECIPIENTS_95 = 'whatsapp_recipients_95';
    case WHATSAPP_QUALITY_DROPPED = 'whatsapp_quality_dropped';
    case WHATSAPP_LIMIT_CHANGED = 'whatsapp_limit_changed';
    case WHATSAPP_ACCOUNT_UPDATE = 'whatsapp_account_update';
    case AdminBroadcast = 'admin_broadcast';
    case BOOKING_REQUEST = 'booking_request';
    case BOOKING_CONFIRMED = 'booking_confirmed';
    case BOOKING_CANCELLED = 'booking_cancelled';
    case BOOKING_LINK_PAUSED = 'booking_link_paused';
    case BOOKING_CONFIRMATION_FAILED = 'booking_confirmation_failed';
    case BOOKING_REQUEST_EXPIRING = 'booking_request_expiring';
    case BOOKING_REQUEST_EXPIRED = 'booking_request_expired';

    public function value(): string
    {
        return $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::STORAGE_80 => 'Storage at 80%',
            self::STORAGE_95 => 'Storage at 95%',
            self::STORAGE_FULL => 'Storage Full',
            self::PATIENT_LIMIT_REACHED => 'Patient Limit Reached',
            self::SUB_EXPIRY_7D => 'Subscription Expiring in 7 Days',
            self::SUB_EXPIRY_1D => 'Subscription Expiring Tomorrow',
            self::SUB_EXPIRED => 'Subscription Expired',
            self::SUB_RENEWAL_GRACE => 'Subscription Renewal Reminder',
            self::ACCOUNT_SUSPENDED => 'Account Suspended',
            self::ACCOUNT_REACTIVATED => 'Account Reactivated',
            self::THERAPIST_CREATION_POST_COMMIT_FAILED => 'Therapist Creation Follow-up Failed',
            self::THERAPIST_ACTIVATION_MESSAGE_FAILED => 'Therapist Activation WhatsApp Failed',
            self::ADDON_EXPIRY_1D => 'Add-on Expiring Tomorrow',
            self::REFERRAL_GIFT_GRANTED => 'Referral Gift Granted',
            self::EXPORT_READY => 'Export Ready',
            self::EXPORT_FAILED => 'Export Failed',
            self::BACKUP_FAILED => 'Database Backup Failed',
            self::EXERCISE_LIBRARY_IMPORT_FINISHED => 'Exercise Library Import Finished',
            self::EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED => 'Exercise Library Images Backfill Finished',
            self::WHATSAPP_RECIPIENTS_80 => 'WhatsApp Recipients at 80%',
            self::WHATSAPP_RECIPIENTS_95 => 'WhatsApp Recipients at 95%',
            self::WHATSAPP_QUALITY_DROPPED => 'WhatsApp Quality Dropped',
            self::WHATSAPP_LIMIT_CHANGED => 'WhatsApp Messaging Limit Changed',
            self::WHATSAPP_ACCOUNT_UPDATE => 'WhatsApp Account Update',
            self::AdminBroadcast => 'Admin Broadcast',
            self::BOOKING_REQUEST => 'Booking Request',
            self::BOOKING_CONFIRMED => 'Online Booking',
            self::BOOKING_CANCELLED => 'Booking Cancelled',
            self::BOOKING_LINK_PAUSED => 'Booking Link Paused',
            self::BOOKING_CONFIRMATION_FAILED => 'Booking Confirmation Not Delivered',
            self::BOOKING_REQUEST_EXPIRING => 'Booking Request Expiring',
            self::BOOKING_REQUEST_EXPIRED => 'Booking Request Expired',
        };
    }

    public function isSystemAlert(): bool
    {
        return true;
    }
}
