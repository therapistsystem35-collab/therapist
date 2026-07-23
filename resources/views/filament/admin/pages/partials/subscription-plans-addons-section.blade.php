<section
    class="subscription-plans-page__grid-section subscription-plans-page__addons-section"
    aria-labelledby="subscription-plans-addons-heading"
>
    <div class="subscription-plans-page__section-head">
        <div class="subscription-plans-page__section-copy">
            <h2 id="subscription-plans-addons-heading" class="subscription-plans-page__section-title">Add-ons</h2>
            <p class="subscription-plans-page__section-subtitle">
                Optional products billed separately from subscription plans.
            </p>
        </div>
    </div>

    @if ($this->addons->isEmpty())
        <div
            class="subscription-plans-page__filter-empty"
            role="status"
            aria-live="polite"
        >
            <p class="subscription-plans-page__filter-empty-title">No add-ons configured</p>
            <p class="subscription-plans-page__filter-empty-sub">Seed the add-on catalog to manage pricing here.</p>
        </div>
    @else
        <div class="subscription-plans-page__grid subscription-plans-page__addons-grid">
            @foreach ($this->addons as $addon)
                @php
                    $addonRow = \App\Filament\Admin\Pages\SubscriptionPlans::addonToRowPayload($addon);
                    $isActive = (bool) $addon->is_active;
                    $stateBadge = $isActive ? 'success' : 'neutral';
                    $stateLabel = $isActive ? 'Active' : 'Inactive';
                    $amount = (float) $addon->price;
                    $priceLabel = '$'.($amount === floor($amount) ? number_format($amount, 0) : number_format($amount, 2));
                @endphp

                <article
                    class="subscription-plans-page__plan subscription-plans-page__plan--addon subscription-plans-page__plan--{{ $isActive ? 'active' : 'inactive' }}"
                    aria-label="{{ $addon->name }} add-on card"
                    wire:key="addon-catalog-card-{{ $addon->id }}"
                >
                    <div class="subscription-plans-page__plan-top">
                        <div class="subscription-plans-page__addon-identity">
                            <span class="subscription-plans-page__addon-icon" aria-hidden="true">
                                <x-heroicon-o-sparkles class="size-5" />
                            </span>
                            <div class="min-w-0">
                                <h3 class="subscription-plans-page__plan-name">{{ $addon->name }}</h3>
                                <p class="subscription-plans-page__plan-subtle">
                                    Monthly add-on for the physio AI chat widget.
                                </p>
                            </div>
                        </div>

                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $stateBadge }}">
                            {{ $stateLabel }}
                        </span>
                    </div>

                    <div class="subscription-plans-page__pricing subscription-plans-page__pricing--addon" aria-label="Price">
                        <span class="subscription-plans-page__price-amount">{{ $priceLabel }}</span>
                        <span class="subscription-plans-page__price-period">/ month</span>
                    </div>

                    <div class="subscription-plans-page__addon-meta">
                        <span class="subscription-plans-page__meta-label">Catalog key</span>
                        <span class="subscription-plans-page__meta-value">{{ $addon->addon_key }}</span>
                    </div>

                    <div class="subscription-plans-page__plan-actions subscription-plans-page__plan-actions--addon" aria-label="Add-on actions">
                        <button
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                            type="button"
                            x-on:click.stop="openEditAddonModal(@js($addonRow))"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit pricing</span>
                        </button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
