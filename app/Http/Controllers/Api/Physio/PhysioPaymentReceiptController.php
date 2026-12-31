<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Services\PaymentReceiptService;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The receipt of one of the signed-in therapist's own payments. A GET, so it stays open when read only. */
final class PhysioPaymentReceiptController
{
    public function __invoke(Request $request, string $payment, PaymentReceiptService $receipts): Response
    {
        $found = $receipts->findForTherapist((int) EncryptedId::decode($payment), (int) $request->user()->id);

        abort_if($found === null, 404);

        $locale = PublicLocale::normalize(app()->getLocale());

        return response($receipts->pdf($found, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.PaymentReceiptService::fileName($found).'"',
        ]);
    }
}
