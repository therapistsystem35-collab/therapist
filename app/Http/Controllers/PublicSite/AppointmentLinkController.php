<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Appointments\Actions\RecordAppointmentLinkClickAction;
use App\Domains\Appointments\Actions\ResolveAppointmentContactLinkAction;
use App\Domains\Appointments\Actions\ResolveAppointmentMapLinkAction;
use App\Domains\Appointments\DTO\AppointmentLinkTarget;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The map and contact buttons of WhatsApp appointment messages. Public and throttled; the route's
 * PrivatePageHeaders keeps them out of indexes, caches and referrers. Unknown and expired codes
 * get the same neutral 404 page.
 */
final class AppointmentLinkController
{
    public function __construct(private readonly RecordAppointmentLinkClickAction $recordClick) {}

    public function map(Request $request, string $code, ResolveAppointmentMapLinkAction $action): Response
    {
        return $this->respond($request, $action->execute($code), AppointmentLinkPurpose::Map);
    }

    public function contact(Request $request, string $code, ResolveAppointmentContactLinkAction $action): Response
    {
        return $this->respond($request, $action->execute($code), AppointmentLinkPurpose::Contact);
    }

    private function respond(Request $request, AppointmentLinkTarget $target, AppointmentLinkPurpose $linkPurpose): Response
    {
        if ($target->found && $target->appointmentId !== null) {
            $this->recordClick->execute($target->appointmentId, $linkPurpose, $request->ip(), $request->userAgent());
        }

        $purpose = $linkPurpose->value;

        if ($request->wantsJson()) {
            if ($target->redirectUrl !== null) {
                return response()->json([
                    'redirect' => $target->redirectUrl,
                ]);
            }

            return response()->json($this->payload($target, $purpose), $target->found ? 200 : 404);
        }

        if ($target->redirectUrl !== null) {
            return redirect()->away($target->redirectUrl);
        }

        return app(SpaController::class)
            ->appointmentLink()
            ->setStatusCode($target->found ? 200 : 404);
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
