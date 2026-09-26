@php
    $catalog = $this->catalog;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/seeds.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/seeds.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="seeds-page"
        x-data="{
            confirmOpen: false,
            seedSubmitting: false,
            pendingSeedKey: null,
            pendingTitle: '',
            pendingBody: '',
            catalogByKey: @js(collect($catalog)->keyBy('key')->all()),
            openConfirm(key) {
                const item = this.catalogByKey[key];
                if (! item) {
                    return;
                }
                this.pendingSeedKey = key;
                this.pendingTitle = item.confirm_title;
                this.pendingBody = item.confirm_body;
                this.confirmOpen = true;
            },
            closeConfirm() {
                if (this.seedSubmitting) {
                    return;
                }
                this.confirmOpen = false;
                this.pendingSeedKey = null;
                this.pendingTitle = '';
                this.pendingBody = '';
            },
            confirmSeed() {
                if (this.seedSubmitting || ! this.pendingSeedKey) {
                    return;
                }
                this.seedSubmitting = true;
                const key = this.pendingSeedKey;
                $wire.runCatalogSeeder(key)
                    .catch(() => {})
                    .finally(() => {
                        this.seedSubmitting = false;
                        this.confirmOpen = false;
                        this.pendingSeedKey = null;
                        this.pendingTitle = '';
                        this.pendingBody = '';
                    });
            },
        }"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('admin-seeds', confirmOpen)"
    >
        <x-ui.admin-page-header
            title="Seeds"
            subtitle="Run catalog seeders for staging and production. Each action is idempotent and requires confirmation."
        />

        <section class="seeds-page__list" aria-label="Catalog seeders">
            @foreach ($catalog as $item)
                <article class="seeds-page__card">
                    <div class="seeds-page__card-copy">
                        <h2 class="seeds-page__card-title">{{ $item['label'] }}</h2>
                        <p class="seeds-page__card-desc">{{ $item['description'] }}</p>
                    </div>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-on:click="openConfirm(@js($item['key']))"
                    >
                        <span class="pcd-btn__label">{{ $item['button_label'] }}</span>
                    </button>
                </article>
            @endforeach
        </section>

        <x-confirm-modal
            title="Run catalog seeder?"
            alpine-show="confirmOpen"
            alpine-close-method="closeConfirm"
            lock-when="seedSubmitting"
            dialog-id="admin-seeds-confirm"
        >
            <p class="tm-confirm-text">
                <strong x-text="pendingTitle"></strong>
            </p>
            <p class="tm-confirm-hint" x-text="pendingBody"></p>
            <x-slot:footer>
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="seedSubmitting"
                    x-on:click="closeConfirm()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="seedSubmitting"
                    x-on:click="confirmSeed()"
                >
                    <x-loading.busy-button
                        alpine-busy="seedSubmitting"
                        idle-label="Run seeder"
                        busy-label="Seeding…"
                    />
                </button>
            </x-slot:footer>
        </x-confirm-modal>
    </div>
</x-filament::page>
