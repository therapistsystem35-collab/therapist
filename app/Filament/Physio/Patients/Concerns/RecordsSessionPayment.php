<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Core\Logging\LogRedactor;
use App\Core\Support\Exceptions\DuplicatePaymentMutationException;
use App\Domains\Finance\Actions\RecordSessionPaymentAction;
use App\Domains\Finance\DTO\RecordSessionPaymentData;
use App\Domains\Finance\Exceptions\SystemCategoryNotFoundException;
use App\Domains\Finance\Support\CurrencyHelper;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

trait RecordsSessionPayment
{
    protected function sessionPaymentCurrencySymbol(): string
    {
        return CurrencyHelper::symbol('USD');
    }

    protected function minimumPaymentDisplayAmount(): float
    {
        return 0.01;
    }

    protected function paymentAmountInputStep(): string
    {
        return '0.01';
    }

    /**
     * @return array<string, list<string>>
     */
    protected function paymentDisplayAmountRules(string $field): array
    {
        return [
            $field => ['required', 'numeric', 'min:0.01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function paymentDisplayAmountMessages(string $field): array
    {
        return [
            "{$field}.required" => 'Amount is required.',
            "{$field}.min" => $this->paymentStorageAmountFailureMessage(),
        ];
    }

    protected function paymentStorageAmountFailureMessage(): string
    {
        return 'Amount must be greater than zero.';
    }

    /**
     * Format a session payment total in USD (session fees are always stored in USD).
     */
    protected function formatSessionPaymentTotal(float $storageAmount): string
    {
        return CurrencyHelper::symbol('USD').number_format($storageAmount, 2, '.', ',');
    }

    /**
     * Session payment amounts are entered and stored in USD regardless of therapist display currency.
     *
     * @throws ValidationException
     */
    protected function resolvePaymentStorageAmount(float|string|null $displayAmount): float
    {
        $normalized = CurrencyHelper::normalizeAmountInput((string) ($displayAmount ?? ''));
        $storageAmount = round((float) $normalized, 2);

        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'amount' => $this->paymentStorageAmountFailureMessage(),
            ]);
        }

        return $storageAmount;
    }

    /**
     * Persist a session-fee transaction. Returns true on success, false when
     * the finance write failed (caller keeps any prior clinical save).
     */
    protected function recordSessionPayment(
        string $patientName,
        string $sessionDate,
        float $storageAmount,
        string $transactionDate,
        string $failureTitle = 'Payment could not be recorded',
    ): bool {
        try {
            app(RecordSessionPaymentAction::class)->execute(
                new RecordSessionPaymentData(
                    patientName: $patientName,
                    sessionDate: $sessionDate,
                    amount: $storageAmount,
                    transactionDate: $transactionDate,
                    therapistId: (int) auth()->id(),
                ),
            );

            return true;
        } catch (DuplicatePaymentMutationException $e) {
            $this->notifyError($failureTitle.': '.$e->getMessage());

            return false;
        } catch (ValidationException $e) {
            $messages = collect($e->errors())->flatten()->take(3)->implode(' ');
            $this->notifyError(
                $failureTitle.($messages !== '' ? ': '.$messages : '.')
            );

            return false;
        } catch (SystemCategoryNotFoundException $e) {
            $this->notifyError($failureTitle.': Session Fees category is missing.');
            Log::error('Session payment failed — system category missing', [
                'exception' => LogRedactor::exceptionContext($e, request()->fullUrl(), auth()->id()),
            ]);

            return false;
        } catch (Throwable $e) {
            $this->notifyError($failureTitle.'. Please try again.');
            Log::error('Session payment failed', [
                'exception' => LogRedactor::exceptionContext($e, request()->fullUrl(), auth()->id()),
            ]);

            return false;
        }
    }
}
