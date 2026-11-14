<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\Reminders;
use App\Filament\Physio\Pages\Subscription as SubscriptionPage;
use App\Filament\Physio\Support\PhysioFeatureLock;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Sidebar plan locks: a page using LocksBehindPlanFeature marks its nav item locked with the
 * plan that unlocks it, from the same PhysioFeatureLock answer its lock screen uses.
 */

function navLockTherapist(string $plan): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $features = $plan === 'starter'
        ? SubscriptionPlanFeatureCatalog::starterFeatures()
        : SubscriptionPlanFeatureCatalog::basicFeatures();
    $planRow = SubscriptionPlan::factory()->create(['features' => $features, 'is_free_trial' => false]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $planRow->id]);

    return $user->fresh(['therapistProfile']);
}

/** A purchasable catalogue plan that includes reminders (automation). */
function navLockCatalogPlan(string $name, int $price): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create([
        'name' => $name,
        'price' => $price,
        'is_active' => true,
        'is_free_trial' => false,
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
}

function navLockXPath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();

    return new DOMXPath($dom);
}

/** The desktop sidebar link to the Reminders page. */
function navLockRemindersLink(string $html): DOMElement
{
    $path = parse_url(Reminders::getUrl(panel: 'physio'), PHP_URL_PATH);
    $links = navLockXPath($html)->query('//a[@data-sidebar="menu-button"]');

    foreach ($links as $link) {
        if (parse_url((string) $link->getAttribute('href'), PHP_URL_PATH) === $path) {
            return $link;
        }
    }

    throw new RuntimeException('No sidebar link to Reminders.');
}

/**
 * @return list<string> the distinct paths of the sidebar links marked plan-locked
 */
function navLockLockedPaths(string $html): array
{
    $paths = [];

    foreach (navLockXPath($html)->query('//a[@data-sidebar="menu-button"][@data-plan-locked="true"]') as $link) {
        $paths[] = (string) parse_url((string) $link->getAttribute('href'), PHP_URL_PATH);
    }

    return array_values(array_unique($paths));
}

function navLockText(DOMElement $element, string $class): ?string
{
    $node = navLockXPath($element->ownerDocument->saveHTML($element))
        ->query('//*[contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")]')
        ->item(0);

    return $node === null ? null : trim(preg_replace('/\s+/', ' ', $node->textContent));
}

/** The mobile More links that open the upsell dialog. */
function navLockMobileTriggers(string $html): DOMNodeList
{
    return navLockXPath($html)->query('//a[contains(@class, "physio-mobile-more__link")][@data-plan-lock-dialog]');
}

it('marks WhatsApp reminders locked with the Basic plan for a Starter therapist, on every page', function (): void {
    navLockCatalogPlan(SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME, 30);
    $this->actingAs(navLockTherapist('starter'));

    foreach ([Dashboard::getUrl(panel: 'physio'), Reminders::getUrl(panel: 'physio')] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        $link = navLockRemindersLink($html);

        expect($link->getAttribute('data-plan-locked'))->toBe('true')
            ->and(navLockText($link, 'tl-nav-plan-lock__pill'))->toBe('Basic')
            ->and(navLockText($link, 'tl-nav-plan-lock__sr'))->toBe(', locked. Available on the Basic plan.')
            ->and($html)->toContain('title="Available on the Basic plan"')
            // Collapsed-sidebar tooltip names the item and the plan.
            ->and($html)->toContain('WhatsApp reminders · Available on the Basic plan')
            // It stays a normal link: not disabled, not a ghost.
            ->and($link->hasAttribute('aria-disabled'))->toBeFalse()
            ->and($link->hasAttribute('data-nav-ghost'))->toBeFalse()
            // Only Reminders is gated today (the sidebar markup can render more than once per page).
            ->and(navLockLockedPaths($html))->toBe([parse_url(Reminders::getUrl(panel: 'physio'), PHP_URL_PATH)])
            // The mobile More list carries the same pill.
            ->and(navLockXPath($html)->query('//a[contains(@class, "physio-mobile-more__link")]//*[@data-plan-pill]')->length)->toBeGreaterThanOrEqual(1);
    }
});

it('opens an upsell dialog from the locked nav item instead of navigating to the page', function (): void {
    navLockCatalogPlan(SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME, 30);
    $this->actingAs(navLockTherapist('starter'));

    $html = $this->get(Dashboard::getUrl(panel: 'physio'))->assertOk()->getContent();
    $link = navLockRemindersLink($html);

    // The trigger: keeps the real href (new tab / no JS land on the lock screen) but no SPA
    // navigation, and carries the dialog copy.
    expect($link->getAttribute('href'))->toBe(Reminders::getUrl(panel: 'physio'))
        ->and($link->hasAttribute('data-plan-lock-dialog'))->toBeTrue()
        ->and($link->hasAttribute('wire:navigate'))->toBeFalse()
        ->and($link->getAttribute('aria-haspopup'))->toBe('dialog')
        ->and($link->getAttribute('data-plan-lock-title'))->toBe('WhatsApp reminders are on the Basic plan.')
        ->and($link->getAttribute('data-plan-lock-chip'))->toBe('Basic plan')
        ->and($link->getAttribute('data-plan-lock-body'))->toContain('WhatsApp reminder before each appointment')
        ->and($link->getAttribute('data-plan-lock-body'))->toContain('comes back when you upgrade');

    // The mobile More entry opens the same dialog.
    $mobile = navLockMobileTriggers($html);
    expect($mobile->length)->toBe(1);
    $mobileLink = $mobile->item(0);
    expect($mobileLink->hasAttribute('wire:navigate'))->toBeFalse()
        ->and($mobileLink->getAttribute('data-plan-lock-title'))->toBe('WhatsApp reminders are on the Basic plan.')
        ->and($mobileLink->getAttribute('data-plan-lock-chip'))->toBe('Basic plan');

    // One shared dialog in the shell, upgrading to the Subscription page.
    $xpath = navLockXPath($html);
    $dialogs = $xpath->query('//dialog[@id="tl-plan-lock-dialog"]');
    expect($dialogs->length)->toBe(1);
    $dialog = $dialogs->item(0);
    $upgrade = $xpath->query('.//a[@data-plan-lock-upgrade]', $dialog)->item(0);

    expect($dialog->getAttribute('aria-labelledby'))->toBe('tl-plan-lock-dialog-title')
        ->and($upgrade)->not->toBeNull()
        ->and($upgrade->getAttribute('href'))->toBe(SubscriptionPage::getUrl(panel: 'physio'))
        ->and(trim($upgrade->textContent))->toBe('Upgrade plan')
        ->and($xpath->query('.//button[normalize-space(.)="Not now"]', $dialog)->length)->toBe(1)
        ->and($xpath->query('.//button[@aria-label="Close"]', $dialog)->length)->toBe(1);
});

it('still opens the lock screen from the locked nav item', function (): void {
    navLockCatalogPlan(SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME, 30);
    $this->actingAs(navLockTherapist('starter'));

    $href = navLockRemindersLink($this->get(Dashboard::getUrl(panel: 'physio'))->getContent())->getAttribute('href');

    $this->get($href)
        ->assertOk()
        ->assertSee('tl-feature-lock', false)
        ->assertSee('WhatsApp reminders are on the Basic plan.')
        ->assertSee('Upgrade plan');
});

it('shows no lock to a therapist whose plan includes reminders', function (): void {
    navLockCatalogPlan(SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME, 30);
    $this->actingAs(navLockTherapist('basic'));

    $html = $this->get(Dashboard::getUrl(panel: 'physio'))->assertOk()->getContent();
    $link = navLockRemindersLink($html);

    expect($link->hasAttribute('data-plan-locked'))->toBeFalse()
        ->and($link->hasAttribute('data-plan-lock-dialog'))->toBeFalse()
        ->and($link->hasAttribute('wire:navigate'))->toBeTrue()
        ->and(navLockMobileTriggers($html)->length)->toBe(0)
        ->and(navLockText($link, 'tl-nav-plan-lock__pill'))->toBeNull()
        ->and(trim($link->textContent))->toBe('WhatsApp reminders')
        ->and($html)->not->toContain('data-plan-pill')
        ->and(Reminders::getNavigationBadge())->toBeNull();
});

it('names the same plan in the sidebar as on the lock screen', function (): void {
    // The cheapest purchasable plan with reminders wins, whatever its name.
    navLockCatalogPlan(SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME, 30);
    navLockCatalogPlan('Clinic Lite', 20);
    $this->actingAs(navLockTherapist('starter'));

    $link = navLockRemindersLink($this->get(Dashboard::getUrl(panel: 'physio'))->getContent());
    $lock = Livewire::test(Reminders::class)->viewData('lock');

    expect($lock['planName'])->toBe('Clinic Lite')
        ->and(navLockText($link, 'tl-nav-plan-lock__pill'))->toBe($lock['planName'])
        ->and(Reminders::getNavigationBadge())->toBe($lock['planName'])
        ->and(Reminders::getNavigationBadgeTooltip())->toBe('Available on the Clinic Lite plan')
        ->and(Reminders::getNavigationBadgeColor())->toBe('gray');
});

it('says Locked and names no plan when no purchasable plan includes reminders', function (): void {
    $this->actingAs(navLockTherapist('starter'));

    $html = $this->get(Dashboard::getUrl(panel: 'physio'))->getContent();
    $link = navLockRemindersLink($html);

    expect(navLockText($link, 'tl-nav-plan-lock__pill'))->toBe('Locked')
        ->and(navLockText($link, 'tl-nav-plan-lock__sr'))->toBe(', locked. Not on your plan.')
        // The upsell dialog names no plan either, and still upgrades through the Subscription page.
        ->and($link->getAttribute('data-plan-lock-title'))->toBe('WhatsApp reminders are not on your plan.')
        ->and($link->getAttribute('data-plan-lock-chip'))->toBe('Locked')
        ->and(navLockMobileTriggers($html)->item(0)?->getAttribute('data-plan-lock-chip'))->toBe('Locked')
        ->and(navLockXPath($html)->query('//dialog[@id="tl-plan-lock-dialog"]//a[@data-plan-lock-upgrade]')->item(0)?->getAttribute('href'))
        ->toBe(SubscriptionPage::getUrl(panel: 'physio'));

    $this->get($link->getAttribute('href'))->assertOk()->assertSee('WhatsApp reminders are not on your plan.');
});

it('reads the plan once per request however often the nav asks', function (): void {
    navLockCatalogPlan(SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME, 30);
    $this->actingAs(navLockTherapist('starter'));
    Filament::setCurrentPanel(Filament::getPanel('physio'));

    $ask = static function (): void {
        Reminders::getNavigationItems();
        Reminders::getNavigationBadge();
        Reminders::getNavigationBadgeTooltip();
        Reminders::getNavigationBadgeColor();
        Reminders::isPlanFeatureLocked();
    };

    DB::flushQueryLog();
    DB::enableQueryLog();
    $ask();
    $first = count(DB::getQueryLog());
    DB::flushQueryLog();
    $ask();
    $ask();
    $again = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($first)->toBeGreaterThan(0)
        ->and($again)->toBe(0)
        ->and(PhysioFeatureLock::current())->toBe(PhysioFeatureLock::current());
});
