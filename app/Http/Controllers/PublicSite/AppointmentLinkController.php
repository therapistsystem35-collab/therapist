<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Appointments\Actions\ResolveAppointmentContactLinkAction;
use App\Domains\Appointments\Actions\ResolveAppointmentMapLinkAction;
use App\Domains\Appointments\DTO\AppointmentLinkTarget;
use Symfony\Component\HttpFoundation\Response;

/**
 * The map and contact buttons of WhatsApp appointment messages. Public and throttled; the route's
 * PrivatePageHeaders keeps them out of indexes, caches and referrers. Unknown and expired codes
 * get the same neutral 404 page.
 */
final class AppointmentLinkController
{
    public function map(string $code, ResolveAppointmentMapLinkAction $action): Response
    {
        return $this->respond($action->execute($code), 'map');
    }

    public function contact(string $code, ResolveAppointmentContactLinkAction $action): Response
    {
        return $this->respond($action->execute($code), 'contact');
    }

    private function respond(AppointmentLinkTarget $target, string $purpose): Response
    {
        if (request()->wantsJson()) {
            if ($target->redirectUrl !== null) {
                return response()->json([
                    'redirect' => $target->redirectUrl,
                ]);
            }

            return response()->json($this->payload($target, $purpose), $target->found ? 200 : 404);
        }

        return match (true) {
            ! $target->found => response()->view('appointment-links.show', ['target' => $target, 'purpose' => $purpose], 404),
            $target->redirectUrl !== null => redirect()->away($target->redirectUrl),
            default => response()->view('appointment-links.show', ['target' => $target, 'purpose' => $purpose]),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AppointmentLinkTarget $target, string $purpose): array
    {
        return [
            'found' => $target->found,
            'purpose' => $purpose,
            'location_name' => $target->locationName,
            'address' => $target->address,
            'phone_display' => $target->phoneDisplay,
            'phone_e164' => $target->phoneE164,
            'copy' => [
                'en' => trans('appointment_links', [], 'en'),
                'ar' => trans('appointment_links', [], 'ar'),
            ],
        ];
    }
}
