<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domains\Automation\Actions\ApplyTwilioStatusCallbackAction;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Twilio\Security\RequestValidator;

/**
 * Receives Twilio delivery receipts. Every request must carry a valid
 * X-Twilio-Signature; anything else is rejected before touching the database.
 */
final class TwilioStatusCallbackController extends Controller
{
    public function __invoke(Request $request, ApplyTwilioStatusCallbackAction $action): Response
    {
        $token = (string) config('services.twilio.token');
        $signature = (string) $request->header('X-Twilio-Signature', '');

        if ($token === '' || $signature === '') {
            abort(403);
        }

        $validator = new RequestValidator($token);

        if (! $validator->validate($signature, $request->fullUrl(), $request->post())) {
            abort(403);
        }

        $action->execute($request->post());

        return response('', 204);
    }
}
