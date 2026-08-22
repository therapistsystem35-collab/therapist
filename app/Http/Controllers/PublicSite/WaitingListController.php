<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Logging\LogRedactor;
use App\Domains\WaitingList\Actions\JoinWaitingListAction;
use App\Domains\WaitingList\DTOs\JoinWaitingListData;
use App\Domains\WaitingList\Support\WaitingListVisibility;
use App\Http\Requests\PublicSite\JoinWaitingListRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class WaitingListController extends Controller
{
    public const RATE_LIMIT_MESSAGE = 'Too many waiting-list attempts from your network. Please try again later.';

    public const FAILURE_MESSAGE = 'We could not save your details right now. Please try again in a moment.';

    public const SUCCESS_MESSAGE = 'You are on the waitlist. We will be in touch soon.';

    public function store(
        JoinWaitingListRequest $request,
        JoinWaitingListAction $joinWaitingList,
    ): RedirectResponse|JsonResponse {
        if (! WaitingListVisibility::isOpen()) {
            throw new NotFoundHttpException;
        }

        $validated = $request->validated();
        $phoneDigits = preg_replace('/\D+/', '', $validated['phone']) ?? '';

        try {
            $joinWaitingList->execute(new JoinWaitingListData(
                fullName: $validated['full_name'],
                phone: $validated['phone'],
                phoneDigits: $phoneDigits,
                email: $validated['email'] ?? null,
                ipAddress: $request->ip(),
            ));
        } catch (Throwable $exception) {
            Log::error('waiting_list.join_failed', [
                'exception_type' => $exception::class,
                'message' => LogRedactor::maskSensitiveSubstrings($exception::class),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => self::FAILURE_MESSAGE,
                ], 500);
            }

            return redirect()
                ->to(route('public.home').'#waiting-list')
                ->withInput($request->safe()->only(['full_name', 'phone', 'email']))
                ->with('waiting_list_error', self::FAILURE_MESSAGE);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => self::SUCCESS_MESSAGE,
            ]);
        }

        return redirect()
            ->to(route('public.home').'#waiting-list')
            ->with('waiting_list_success', self::SUCCESS_MESSAGE);
    }
}
