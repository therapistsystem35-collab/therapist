<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A payment in the billing table; `*_title` is the full text when the shown text was shortened, else ''. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PaymentRowData extends Data
{
    public function __construct(
        public string $id,
        /** The therapist profile, encrypted; null when the payer has none. */
        public ?string $therapistId,
        public string $therapistName,
        public string $therapistNameTitle,
        public string $therapistNameFull,
        public string $therapistEmail,
        public string $therapistEmailTitle,
        public string $therapistInitials,
        public string $planName,
        public string $planNameTitle,
        public string $planNameFull,
        public string $amount,
        public string $amountRaw,
        public string $currency,
        public string $statusLabel,
        public string $statusVariant,
        /** Y-m-d, or — */
        public string $billingDate,
        public string $invoiceNumber,
        public string $invoiceNumberTitle,
        /** Whish payments only: did the status answer state the amount and currency. */
        public ?bool $amountVerified,
    ) {}

    /** @param  array<string, mixed>  $row  PaymentTableRowFormatter row */
    public static function forRow(array $row): self
    {
        $profileId = $row['therapist_profile_id'] ?? null;

        return new self(
            id: EncryptedId::encode((int) $row['id']),
            therapistId: $profileId !== null ? EncryptedId::encode((int) $profileId) : null,
            therapistName: (string) $row['therapist_name'],
            therapistNameTitle: (string) $row['therapist_name_title'],
            therapistNameFull: (string) $row['therapist_name_full'],
            therapistEmail: (string) $row['therapist_email'],
            therapistEmailTitle: (string) $row['therapist_email_title'],
            therapistInitials: (string) $row['therapist_initials'],
            planName: (string) $row['plan_name'],
            planNameTitle: (string) $row['plan_name_title'],
            planNameFull: (string) $row['plan_name_full'],
            amount: (string) $row['amount'],
            amountRaw: (string) $row['amount_raw'],
            currency: (string) $row['currency'],
            statusLabel: (string) $row['status_label'],
            statusVariant: (string) $row['status_variant'],
            billingDate: (string) $row['billing_date'],
            invoiceNumber: (string) $row['invoice_number'],
            invoiceNumberTitle: (string) $row['invoice_number_title'],
            amountVerified: $row['amount_verified'],
        );
    }
}
