<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use App\Filament\Concerns\HasAnalyticsPeriod;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class Analytics extends Page
{
    use HasAnalyticsPeriod;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?string $title = 'Analytics';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'analytics';

    protected string $view = 'filament.admin.pages.analytics';

    /** @var array<string, bool> sections whose data has been loaded for the current filters */
    public array $ready = [];

    protected AdminAnalyticsService $analytics;

    protected TherapistUserSelectRepository $therapistUserSelectRepository;

    public function boot(
        AdminAnalyticsService $analytics,
        TherapistUserSelectRepository $therapistUserSelectRepository,
    ): void {
        $this->analytics = $analytics;
        $this->therapistUserSelectRepository = $therapistUserSelectRepository;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/analytics', navigate: false);

            return;
        }

        $this->queueSections();
    }

    /**
     * Typeahead for the therapist filter. Results stay request-scoped — never
     * assigned to a public Livewire property (N3).
     *
     * @return list<array{user_id: int, name: string}>
     */
    public function suggestTherapists(string $term): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        return collect($this->therapistUserSelectRepository->suggestTherapistsForAdminFilter(trim($term)))
            ->map(static fn (array $row): array => [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'name' => (string) ($row['name'] ?? '—'),
            ])
            ->filter(static fn (array $row): bool => $row['user_id'] > 0)
            ->values()
            ->all();
    }

    public function clearTherapistFilter(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->therapistId = '';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /** Loads one page section. Each section is its own deferred call. */
    public function loadSection(string $key): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        abort_unless(in_array($key, AdminAnalyticsService::SECTIONS, true), 404);

        try {
            $period = $this->resolvePeriod();
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());

            return;
        }

        $this->analytics->section($key, $period);
        $this->ready[$key] = true;
        $this->dispatch('admin-analytics-updated', section: $key);
    }

    /** @return array{seconds:int,label:string} */
    public function getCacheMetaProperty(): array
    {
        try {
            $period = $this->resolvePeriod();
        } catch (ValidationException) {
            return ['seconds' => 0, 'label' => ''];
        }

        $seconds = $this->analytics->cacheTtl('kpi_primary', $period)[0];

        return [
            'seconds' => $seconds,
            'label' => $this->analytics->isPastPeriod($period)
                ? 'Past period: figures are kept for a day'
                : 'Key metrics refresh every '.max(1, (int) round($seconds / 60)).' minutes, charts every 5 to 15',
        ];
    }

    protected function periodChanged(): void
    {
        $this->resetErrorBag();
        $this->ready = [];

        try {
            $this->resolvePeriod();
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            Notification::make()->title('Check the analytics filters')->body(collect($exception->errors())->flatten()->first())->warning()->send();

            return;
        }

        $this->queueSections();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $sections = [];
        $period = null;

        try {
            $period = $this->resolvePeriod();
        } catch (ValidationException) {
            // The error bag already explains it; render skeletons only.
        }

        if ($period !== null) {
            foreach (array_keys(array_filter($this->ready)) as $key) {
                $sections[$key] = $this->analytics->section($key, $period)['view'];
            }
        }

        $options = $this->analytics->getFilterOptions();

        return array_merge(parent::getViewData(), [
            'sections' => $sections,
            'sectionKeys' => AdminAnalyticsService::SECTIONS,
            'planOptions' => $options['plans'],
            'selectedTherapistLabel' => $this->selectedTherapistLabel(),
            'therapistUrls' => $this->therapistUrls($sections),
            'periodSummary' => $period !== null ? $this->summarize($period) : '',
            'fingerprint' => $period?->fingerprint() ?? 'invalid',
        ]);
    }

    private function selectedTherapistLabel(): string
    {
        $id = $this->nullableId($this->therapistId);

        if ($id === null) {
            return '';
        }

        $user = User::query()
            ->whereKey($id)
            ->where('role', UserRole::Therapist->value)
            ->first(['id', 'first_name', 'middle_name', 'last_name']);

        if ($user === null) {
            return '';
        }

        $name = trim($user->fullName());

        return $name !== '' ? $name : 'Therapist #'.$id;
    }

    private function resolvePeriod(): AnalyticsPeriod
    {
        return $this->analytics->buildFilter(
            $this->period,
            $this->dateFrom,
            $this->dateTo,
            $this->compare,
            $this->nullableId($this->planId),
            $this->nullableId($this->therapistId),
        );
    }

    private function queueSections(): void
    {
        if ($this->shouldLoadSectionsSynchronously()) {
            foreach (AdminAnalyticsService::SECTIONS as $key) {
                $this->loadSection($key);
            }

            return;
        }

        $keys = json_encode(AdminAnalyticsService::SECTIONS, JSON_THROW_ON_ERROR);
        // One request per section, in order, so rows appear as they finish.
        $this->js('queueMicrotask(function () { '.$keys.'.reduce(function (chain, key) { return chain.then(function () { return $wire.loadSection(key); }).catch(function () {}); }, Promise.resolve()); })');
    }

    /**
     * Feature tests render the page in-process and need every section in the
     * first response. Pest Browser also runs under the testing env, but it
     * waits on a real HTTP response — building all twelve sections there
     * blows the first navigation attempt.
     */
    private function shouldLoadSectionsSynchronously(): bool
    {
        if (! app()->runningUnitTests()) {
            return false;
        }

        return ! request()->headers->has('sec-fetch-mode');
    }

    /**
     * Existing Therapists-section details page URL per therapist profile id.
     *
     * @param  array<string, array<string, mixed>>  $sections
     * @return array<int, string>
     */
    private function therapistUrls(array $sections): array
    {
        $ids = [];

        foreach ($sections['top']['metrics'] ?? [] as $metric) {
            foreach ($metric['rows'] as $row) {
                $ids[(int) $row['profile_id']] = true;
            }
        }

        foreach ($sections['attention']['rows'] ?? [] as $row) {
            $ids[(int) $row['profile_id']] = true;
        }

        $urls = [];

        foreach (array_keys($ids) as $profileId) {
            $urls[$profileId] = TherapistDetails::getUrl(['therapist_id' => encrypt($profileId)]);
        }

        return $urls;
    }

    private function summarize(AnalyticsPeriod $period): string
    {
        $format = static fn (\Carbon\CarbonInterface $date): string => $date->format('M j, Y');
        $last = $period->effectiveTo()->equalTo($period->to) ? $period->to->subDay() : $period->now;
        $text = $format($period->from).' to '.$format($last);

        if ($period->compare) {
            $text .= ' compared with '.$format($period->previousFrom).' to '.$format($period->previousTo->subDay());
        }

        return $text;
    }
}
