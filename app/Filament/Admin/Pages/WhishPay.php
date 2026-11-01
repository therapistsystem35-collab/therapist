<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Whish\DTO\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Subscriptions\Whish\Support\WhishUrlBuilder;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Throwable;
use UnitEnum;

final class WhishPay extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $navigationLabel = 'Whish Pay';

    protected static ?string $title = 'Whish Pay';

    protected static ?string $slug = 'whish-pay';

    protected static ?int $navigationSort = 22;

    protected string $view = 'filament.admin.pages.whish-pay';

    public ?string $selectedExternalId = null;

    public ?string $panelMessage = null;

    public string $panelMessageType = 'info';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public function mount(): void
    {
        $flash = session('whish_flash');
        if (is_array($flash)) {
            $this->panelMessage = (string) ($flash['message'] ?? '');
            $this->panelMessageType = (string) ($flash['type'] ?? 'info');
            $this->selectedExternalId = isset($flash['external_id']) ? (string) $flash['external_id'] : null;
        }

        if ($this->selectedExternalId === null) {
            $latest = WhishPaymentIntent::query()->latest('id')->value('external_id');
            $this->selectedExternalId = is_string($latest) ? $latest : null;
        }

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            if (is_array($flash)) {
                session()->put('whish_admin_flash', $flash);
            }

            $query = $this->selectedExternalId !== null && $this->selectedExternalId !== ''
                ? '?external_id='.rawurlencode($this->selectedExternalId)
                : '';

            $this->redirect('/next/admin-dashboard/whish-pay'.$query, navigate: false);
        }
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array{
     *     enabled: bool,
     *     configured: bool,
     *     base_url: string,
     *     website_url: string,
     *     public_base_url: string,
     *     currency: string,
     *     success_callback_example: string,
     * }
     */
    public function getConfigSummaryProperty(): array
    {
        $client = app(WhishPayClient::class);
        $publicBase = WhishUrlBuilder::publicBaseUrl();

        return [
            'enabled' => (bool) config('services.whish.enabled'),
            'configured' => $client->isConfigured(),
            'base_url' => (string) config('services.whish.base_url'),
            'website_url' => (string) config('services.whish.website_url'),
            'public_base_url' => $publicBase,
            'currency' => (string) config('services.whish.currency', 'USD'),
            'success_callback_example' => $publicBase.'/whish/callback/success?externalId=EXAMPLE',
        ];
    }

    /**
     * @return Collection<int, WhishPaymentIntent>
     */
    public function getRecentIntentsProperty(): Collection
    {
        return WhishPaymentIntent::query()
            ->latest('id')
            ->limit(15)
            ->get();
    }

    public function getSelectedIntentProperty(): ?WhishPaymentIntent
    {
        if ($this->selectedExternalId === null || $this->selectedExternalId === '') {
            return null;
        }

        return WhishPaymentIntent::query()
            ->where('external_id', $this->selectedExternalId)
            ->first();
    }

    public function selectIntent(string $externalId): void
    {
        $this->selectedExternalId = $externalId;
        $this->panelMessage = null;
    }

    public function payOneDollarTest(WhishCheckoutService $checkout): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        try {
            $result = $checkout->startCheckout(new StartWhishCheckoutData(
                purpose: WhishPaymentPurpose::AdminTest->value,
                amount: 1.0,
                currency: (string) config('services.whish.currency', 'USD'),
                invoice: 'TheraLink admin Whish $1 test',
                initiatedByUserId: (int) Auth::id(),
                context: [
                    'source' => 'admin_whish_pay_page',
                ],
            ));
        } catch (DomainException $exception) {
            $this->panelMessage = $exception->getMessage();
            $this->panelMessageType = 'error';
            $latest = WhishPaymentIntent::query()->latest('id')->first();
            $this->selectedExternalId = $latest?->external_id;

            Notification::make()
                ->title('Whish checkout failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->panelMessage = $exception->getMessage();
            $this->panelMessageType = 'error';

            Notification::make()
                ->title('Whish checkout failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->selectedExternalId = $result->intent->external_id;
        $this->redirect($result->collectUrl, navigate: false);
    }

    public function refreshSelectedStatus(WhishCheckoutService $checkout): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        if ($this->selectedExternalId === null || $this->selectedExternalId === '') {
            $this->panelMessage = 'Select an intent first.';
            $this->panelMessageType = 'error';

            return;
        }

        try {
            $intent = $checkout->refreshStatus($this->selectedExternalId);
            $this->selectedExternalId = $intent->external_id;
            $this->panelMessage = 'Status refresh OK — collect status processed. See event log below.';
            $this->panelMessageType = 'success';

            Notification::make()
                ->title('Status refreshed')
                ->body('Intent '.$intent->external_id.' is now '.$intent->status->value.'.')
                ->success()
                ->send();
        } catch (DomainException $exception) {
            $this->panelMessage = $exception->getMessage();
            $this->panelMessageType = 'error';

            Notification::make()
                ->title('Status refresh failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        } catch (Throwable $exception) {
            report($exception);
            $this->panelMessage = $exception->getMessage();
            $this->panelMessageType = 'error';

            Notification::make()
                ->title('Status refresh failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
