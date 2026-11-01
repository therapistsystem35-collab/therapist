<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Subscriptions\Whish\DTO\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Subscriptions\Whish\Support\WhishUrlBuilder;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use App\Domains\Users\Models\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin Whish Pay test checkout. The $1 charge and status check use WhishCheckoutService.
 * Channel and secret are never returned.
 */
final class AdminWhishPayController
{
    public function show(Request $request): JsonResponse
    {
        $this->authorizeAdmin();
        $validated = $request->validate([
            'external_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $flash = $this->pullFlash();
        $requested = trim((string) ($validated['external_id'] ?? ''));
        if ($requested === '' && is_array($flash) && isset($flash['external_id'])) {
            $requested = trim((string) $flash['external_id']);
        }

        $selected = $requested !== ''
            ? WhishPaymentIntent::query()->where('external_id', $requested)->first()
            : null;

        if ($selected === null && $requested === '') {
            $selected = WhishPaymentIntent::query()->latest('id')->first();
        }

        $client = app(WhishPayClient::class);
        $publicBase = WhishUrlBuilder::publicBaseUrl();

        return response()->json([
            'data' => [
                'config' => [
                    'enabled' => (bool) config('services.whish.enabled'),
                    'configured' => $client->isConfigured(),
                    'base_url' => (string) config('services.whish.base_url'),
                    'website_url' => (string) config('services.whish.website_url'),
                    'public_base_url' => $publicBase,
                    'currency' => (string) config('services.whish.currency', 'USD'),
                    'success_callback_example' => $publicBase.'/whish/callback/success?externalId=EXAMPLE',
                ],
                'flash' => is_array($flash) ? [
                    'type' => (string) ($flash['type'] ?? 'info'),
                    'message' => (string) ($flash['message'] ?? ''),
                ] : null,
                'intents' => WhishPaymentIntent::query()
                    ->latest('id')
                    ->limit(15)
                    ->get()
                    ->map(fn (WhishPaymentIntent $intent): array => $this->listRow($intent))
                    ->values()
                    ->all(),
                'selected' => $selected instanceof WhishPaymentIntent ? $this->detail($selected) : null,
            ],
        ]);
    }

    public function testCheckout(WhishCheckoutService $checkout): JsonResponse
    {
        $admin = $this->authorizeAdmin();

        try {
            $result = $checkout->startCheckout(new StartWhishCheckoutData(
                purpose: WhishPaymentPurpose::AdminTest->value,
                amount: 1.0,
                currency: (string) config('services.whish.currency', 'USD'),
                invoice: 'TheraLink admin Whish $1 test',
                initiatedByUserId: (int) $admin->id,
                context: [
                    'source' => 'admin_whish_pay_page',
                ],
            ));
        } catch (DomainException $exception) {
            return $this->checkoutFailure($exception, reportError: false);
        } catch (Throwable $exception) {
            report($exception);

            return $this->checkoutFailure($exception, reportError: true);
        }

        return response()->json([
            'data' => [
                'external_id' => $result->intent->external_id,
                'collect_url' => $result->collectUrl,
            ],
        ]);
    }

    public function refresh(string $externalId, WhishCheckoutService $checkout): JsonResponse
    {
        $this->authorizeAdmin();
        $externalId = trim($externalId);

        if ($externalId === '') {
            return response()->json(['message' => 'Select an intent first.'], 422);
        }

        try {
            $intent = $checkout->refreshStatus($externalId);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Status refresh OK — collect status processed. See event log below.',
            'toast' => 'Intent '.$intent->external_id.' is now '.$intent->status->value.'.',
            'data' => $this->detail($intent),
        ]);
    }

    private function authorizeAdmin(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pullFlash(): ?array
    {
        $stored = session()->pull('whish_admin_flash');
        if (is_array($stored)) {
            return $stored;
        }

        $flash = session('whish_flash');

        return is_array($flash) ? $flash : null;
    }

    private function checkoutFailure(Throwable $exception, bool $reportError): JsonResponse
    {
        $latest = WhishPaymentIntent::query()->latest('id')->first();

        return response()->json([
            'message' => $exception->getMessage(),
            'data' => [
                'external_id' => $reportError ? null : $latest?->external_id,
            ],
        ], 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function listRow(WhishPaymentIntent $intent): array
    {
        return [
            'external_id' => (string) $intent->external_id,
            'summary' => $intent->purpose->value.' · $'.number_format((float) $intent->amount, 2).' · '.$intent->status->value,
            'last_error' => filled($intent->last_error) ? Str::limit((string) $intent->last_error, 120) : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(WhishPaymentIntent $intent): array
    {
        $events = [];
        foreach (array_reverse($intent->event_log ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $payload = $event['payload'] ?? null;
            $events[] = [
                'at' => (string) ($event['at'] ?? ''),
                'type' => (string) ($event['type'] ?? 'event'),
                'payload_json' => is_array($payload) && $payload !== []
                    ? (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                    : '',
            ];
        }

        $provider = $intent->provider_response ?? new \stdClass;

        return [
            'external_id' => (string) $intent->external_id,
            'status' => $intent->status->value,
            'purpose' => $intent->purpose->value,
            'amount_label' => '$'.number_format((float) $intent->amount, 2).' '.$intent->currency,
            'collect_url' => filled($intent->collect_url) ? (string) $intent->collect_url : '',
            'last_error' => filled($intent->last_error) ? (string) $intent->last_error : '',
            'payer_phone' => filled($intent->payer_phone) ? (string) $intent->payer_phone : '',
            'linked_records' => 'payment #'.($intent->payment_id ?: '—').' · subscription #'.($intent->subscription_id ?: '—'),
            'events' => $events,
            'provider_response_json' => (string) json_encode($provider, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ];
    }
}
