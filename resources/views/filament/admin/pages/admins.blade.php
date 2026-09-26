@php
    $adminsCssVer = @filemtime(public_path('css/filament/Admin/Pages/admins.css')) ?: time();
    $paginator = $this->admins;
    $adminRowsById = $paginator
        ->getCollection()
        ->mapWithKeys(static function (\App\Domains\Users\Models\User $admin): array {
            return [
                (string) $admin->id => [
                    'id' => (int) $admin->id,
                    'first_name' => (string) $admin->first_name,
                    'middle_name' => (string) ($admin->middle_name ?? ''),
                    'last_name' => (string) $admin->last_name,
                    'email' => (string) $admin->email,
                    'phone' => (string) ($admin->phone ?? ''),
                ],
            ];
        })
        ->all();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/admins.css') }}?v={{ $adminsCssVer }}" rel="stylesheet">
    @endpush

    <script
        type="application/json"
        id="admin-users-rows-payload"
        wire:key="admin-users-rows-{{ $paginator->pluck('id')->join('-') }}-{{ $paginator->currentPage() }}"
    >@json($adminRowsById)</script>

    <div
        class="admins-page"
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            adminCreateSubmitting: false,
            adminEditSubmitting: false,
            editingAdminIdLocal: null,
            editDraft: {
                first_name: '',
                middle_name: '',
                last_name: '',
                email: '',
                phone: '',
                password: '',
                password_confirmation: '',
            },
            rowsById: {},
            syncRowsById() {
                var el = document.getElementById('admin-users-rows-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.rowsById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
            closeCreateAdminModal() {
                if (this.adminCreateSubmitting) {
                    return;
                }
                this.createModalOpen = false;
                $wire.resetCreateForm();
            },
            closeCreateAdminModalFromServer() {
                this.createModalOpen = false;
                this.adminCreateSubmitting = false;
            },
            resetEditDraft() {
                this.editingAdminIdLocal = null;
                this.editDraft = {
                    first_name: '',
                    middle_name: '',
                    last_name: '',
                    email: '',
                    phone: '',
                    password: '',
                    password_confirmation: '',
                };
            },
            openEditById(id) {
                var row = this.rowsById[String(id)] || this.rowsById[id];
                if (!row) {
                    return;
                }
                this.editingAdminIdLocal = Number(row.id);
                this.editDraft = {
                    first_name: String(row.first_name ?? ''),
                    middle_name: String(row.middle_name ?? ''),
                    last_name: String(row.last_name ?? ''),
                    email: String(row.email ?? ''),
                    phone: String(row.phone ?? ''),
                    password: '',
                    password_confirmation: '',
                };
                this.editModalOpen = true;
            },
            closeEditAdminModal() {
                if (this.adminEditSubmitting) {
                    return;
                }
                this.editModalOpen = false;
                this.resetEditDraft();
                $wire.resetEditForm();
            },
            closeEditAdminModalFromServer() {
                this.editModalOpen = false;
                this.resetEditDraft();
            },
            submitCreateAdmin(formEl) {
                if (this.adminCreateSubmitting || !formEl?.reportValidity()) {
                    return;
                }
                this.adminCreateSubmitting = true;
                $wire.createAdmin().finally(() => { this.adminCreateSubmitting = false; });
            },
            submitEditAdmin(formEl) {
                if (this.adminEditSubmitting || !formEl?.reportValidity() || !this.editingAdminIdLocal) {
                    return;
                }
                this.adminEditSubmitting = true;
                $wire.submitEditAdminFromClient(Number(this.editingAdminIdLocal), this.editDraft)
                    .finally(() => { this.adminEditSubmitting = false; });
            },
        }"
        x-init="
            syncRowsById();
            const onAdminRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onAdminRowsUpdated);
            document.addEventListener('livewire:navigated', onAdminRowsUpdated);
        "
        x-on:close-create-admin-modal.window="closeCreateAdminModalFromServer()"
        x-on:close-edit-admin-modal.window="closeEditAdminModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen) ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Admins"
            subtitle="Create and manage administrator accounts."
        >
            <x-slot:actions>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                    x-on:click="createModalOpen = true"
                >
                    <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                    <span class="pcd-btn__label">Create admin</span>
                </button>
            </x-slot:actions>
        </x-ui.admin-page-header>

        <section class="admins-page__table-section" aria-label="Administrator accounts">
            <div class="admins-page__table-container">
                <x-loading.table-overlay wire:target="gotoPage,createAdmin,submitEditAdminFromClient" />
                <div class="admins-page__table-scroller">
                    <table class="admins-page__table">
                        <thead>
                            <tr>
                                <th class="admins-page__col-name">Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Created</th>
                                <th class="admins-page__actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($paginator as $admin)
                                @php
                                    $adminName = $admin?->fullName() ?? '';
                                    $adminInitials = $admin?->initials() ?? '';
                                @endphp
                                <tr wire:key="admin-row-{{ $admin->id }}">
                                    <td class="admins-page__col-name">
                                        <div class="admins-page__name">
                                            <span class="admins-page__avatar" aria-hidden="true">
                                                {{ $adminInitials }}
                                            </span>
                                            <div class="admins-page__name-meta">
                                                <p class="admins-page__name-title">{{ $adminName }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $admin->email }}</td>
                                    <td><span class="admins-page__phone">@phoneDisplay($admin->phone)</span></td>
                                    <td>{{ $admin->created_at?->toFormattedDateString() }}</td>
                                    <td class="admins-page__actions-col">
                                        <div class="admins-page__row-actions" role="group" aria-label="Actions for {{ $adminName }}">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                x-on:click="openEditById({{ (int) $admin->id }})"
                                                aria-label="Edit {{ $adminName }}"
                                            >
                                                <x-heroicon-o-pencil class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--danger"
                                                disabled
                                                aria-disabled="true"
                                                title="Delete is not available yet"
                                                aria-label="Delete {{ $adminName }} (not available yet)"
                                            >
                                                <x-heroicon-o-trash class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <x-ui.empty-state
                                            title="No admin accounts yet"
                                            description="Admin accounts will appear here once created."
                                            icon="users"
                                            size="compact"
                                        />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section
            class="admins-page__pagination"
            aria-label="Pagination"
            wire:key="admins-pagination-{{ $paginator->currentPage() }}"
        >
            <x-ui.pagination-footer
                :total="$paginator->total()"
                :per-page="$paginator->perPage()"
                :current-page="$paginator->currentPage()"
                :has-more="$paginator->hasMorePages()"
                :has-prev="$paginator->currentPage() > 1"
                :next-cursor="(string) ($paginator->currentPage() + 1)"
                :prev-cursor="(string) ($paginator->currentPage() - 1)"
                on-next="gotoPage"
                on-prev="gotoPage"
                label="admins"
            />
        </section>

        @include('filament.admin.pages.partials.create-admin-modal')

        <div wire:ignore>
            @include('filament.admin.pages.partials.edit-admin-modal')
        </div>
    </div>
</x-filament::page>
