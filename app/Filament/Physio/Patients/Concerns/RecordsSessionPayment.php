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
    /**
     * @return array{0: string, 1: float} [currency, lbpRate]
     */
    protected function resolveTherapistCurrencyContext(): array
    {
        $profile = auth()->user()?->therapistProfile;

        return [
            $profile?->currency ?? 'USD',
            (float) ($profile?->lbp_rate ?? 90000.0),
        ];
    }

    protected function therapistCurrencySymbol(): string
    {
        [$currency] = $this->resolveTherapistCurrencyContext();

        return CurrencyHelper::symbol($currency);
    }

    /**
     * Format a storage-currency payment total for display (same LBP path as Quick Entry).
     */
    protected function formatSessionPaymentTotal(float $storageAmount): string
    {
        [$currency, $lbpRate] = $this->resolveTherapistCurrencyContext();
        $symbol = CurrencyHelper::symbol($currency);

        if ($currency === 'LBP' && $lbpRate > 0) {
            return $symbol.' '.number_format((int) round($storageAmount * $lbpRate, 0), 0, '.', ',');
        }

        return $symbol.number_format($storageAmount, 2, '.', ',');
    }

    /**
     * Convert a display amount to storage amount using the same Quick Entry path.
     *
     * @throws ValidationException
     */
    protected function resolvePaymentStorageAmount(float|string|null $displayAmount): float
    {
        $normalized = CurrencyHelper::normalizeAmountInput((string) ($displayAmount ?? ''));
        $display = (float) $normalized;
        [$currency, $lbpRate] = $this->resolveTherapistCurrencyContext();
        $storageAmount = CurrencyHelper::resolveStorageAmount($display, $currency, $lbpRate);

        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'amount' => 'Amount must be greater than zero.',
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
