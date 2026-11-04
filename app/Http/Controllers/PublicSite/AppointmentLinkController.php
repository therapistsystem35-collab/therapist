<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Appointments\Actions\RecordAppointmentLinkClickAction;
use App\Domains\Appointments\Actions\ResolveAppointmentContactLinkAction;
use App\Domains\Appointments\Actions\ResolveAppointmentMapLinkAction;
use App\Domains\Appointments\DTO\AppointmentLinkTarget;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Support\Localization\PublicLocale;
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
        $locale = self::locale($request);
        // The public site's language switcher partial reads its labels in the app locale.
        app()->setLocale($locale);
        $data = ['target' => $target, 'purpose' => $purpose, 'locale' => $locale];

        return match (true) {
            ! $target->found => response()->view('appointment-links.show', $data, 404),
            $target->redirectUrl !== null => redirect()->away($target->redirectUrl),
            default => response()->view('appointment-links.show', $data),
        };
    }

    /**
     * The page's own EN | عربي switch (?lang=), then the public site's tl_locale cookie, then the
     * browser's languages, then English. Read only: the page sets no cookie.
     */
    private static function locale(Request $request): string
    {
        foreach ([$request->query('lang'), $request->cookie(PublicLocale::COOKIE_NAME)] as $choice) {
            if (is_string($choice) && PublicLocale::isSupported($choice)) {
                return $choice;
            }
        }

        return $request->getPreferredLanguage(PublicLocale::SUPPORTED) ?? PublicLocale::DEFAULT;
    }
}
