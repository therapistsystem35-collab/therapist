@php
    use App\Domains\Templates\Enums\TemplateLevel;
    use App\Domains\Templates\Enums\TemplateType;
    use App\Domains\Users\Enums\UserRole;
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/templates.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    @php
        $templateRowsById = $this->templates
            ->mapWithKeys(static function (\App\Domains\Templates\Models\Template $template): array {
                $owner = $template->user;
                $isAdminOwner = $owner?->isAdmin() ?? (bool) $template->is_default;
                $type = $template->type instanceof \App\Domains\Templates\Enums\TemplateType
                    ? $template->type->value
                    : (string) $template->type;
                $level = $template->level instanceof \App\Domains\Templates\Enums\TemplateLevel
                    ? $template->level->value
                    : (string) $template->level;

                return [
                    (string) $template->id => [
                        'id' => (int) $template->id,
                        'owner_type' => $isAdminOwner ? 'admin' : 'therapist',
                        'therapist_user_id' => $isAdminOwner ? '' : (string) ($owner?->id ?? ''),
                        'name' => (string) $template->name,
                        'desc' => (string) $template->desc,
                        'type' => $type,
                        'level' => $level,
                        'is_default' => $isAdminOwner ? '1' : '0',
                    ],
                ];
            })
            ->all();
    @endphp
    <script>
        window.adminTemplatesPayload = @js($templateRowsById);
    </script>

    <div
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            templateCreateSubmitting: false,
            templateEditSubmitting: false,
            editingTemplateIdLocal: null,
            editTemplateDraft: {
                template_id: '',
                owner_type: 'admin',
                therapist_user_id: '',
                name: '',
                desc: '',
                type: '',
                level: '',
                is_default: '1',
            },
            templatesById: window.adminTemplatesPayload || {},
            isTherapistOwner() {
                return $wire.createData.owner_type === 'therapist';
            },
            isEditTherapistOwner() {
                return this.editTemplateDraft.owner_type === 'therapist';
            },
            closeCreateTemplateModal() {
                if (this.templateCreateSubmitting) return;
                this.createModalOpen = false;
                $wire.resetCreateForm();
            },
            resetEditTemplateDraft() {
                this.editingTemplateIdLocal = null;
                this.editTemplateDraft = {
                    template_id: '',
                    owner_type: 'admin',
                    therapist_user_id: '',
                    name: '',
                    desc: '',
                    type: '',
                    level: '',
                    is_default: '1',
                };
            },
            openEditTemplateModalById(templateId) {
                var key = String(templateId);
                var row = this.templatesById[key] || this.templatesById[templateId];
                if (!row) return;
                this.editingTemplateIdLocal = Number(row.id);
                this.editTemplateDraft = {
                    template_id: Number(row.id),
                    owner_type: String(row.owner_type ?? 'admin'),
                    therapist_user_id: String(row.therapist_user_id ?? ''),
                    name: String(row.name ?? ''),
                    desc: String(row.desc ?? ''),
                    type: String(row.type ?? ''),
                    level: String(row.level ?? ''),
                    is_default: String(row.is_default ?? '1'),
                };
                this.editModalOpen = true;
            },
            closeEditTemplateModal() {
                if (this.templateEditSubmitting) return;
                this.editModalOpen = false;
                this.resetEditTemplateDraft();
                $wire.resetEditForm();
            },
            closeEditTemplateModalFromServer() {
                this.editModalOpen = false;
                this.resetEditTemplateDraft();
            },
            submitEditTemplate(formEl) {
                if (this.templateEditSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                if (!this.editingTemplateIdLocal) return;
                this.templateEditSubmitting = true;
                $wire
                    .submitEditTemplateFromClient(Number(this.editingTemplateIdLocal), this.editTemplateDraft)
                    .finally(() => { this.templateEditSubmitting = false; });
            },
            submitCreateTemplate(formEl) {
                if (this.templateCreateSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                this.templateCreateSubmitting = true;
                $wire
                    .createTemplate()
                    .finally(() => { this.templateCreateSubmitting = false; });
            },
        }"
        x-on:close-create-template-modal.window="createModalOpen = false"
        x-on:close-edit-template-modal.window="closeEditTemplateModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen) ? 'hidden' : ''"
    >
    <div class="admin-page-shell">
        <div class="admin-page-shell__card templates-page">
            <header class="templates-page__header">
                <div>
                    <h1 class="templates-page__title">Templates</h1>
                </div>
            </header>

            <section class="templates-page__toolbar" aria-label="Template actions">
                <button
                    type="button"
                    class="templates-page__primary-btn"
                    x-on:click="createModalOpen = true"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M12 5v14"></path>
                        <path d="M5 12h14"></path>
                    </svg>
                    Create template
                </button>
            </section>

            <section class="templates-page__grid-section" aria-label="Template library">
                @if ($this->templates->isEmpty())
                    <div class="templates-page__empty" role="status">
                        <p class="templates-page__empty-title">No templates yet</p>
                        <p class="templates-page__empty-sub">
                            Click <strong>Create template</strong> to add the first form template.
                        </p>
                    </div>
                @else
                    <div class="templates-page__grid">
                        @foreach ($this->templates as $template)
                            @php
                                $owner = $template->user;
                                $ownerLabel = $owner === null
                                    ? 'Unassigned'
                                    : ($owner->role === UserRole::Admin->value
                                        ? $owner->fullName().' (Admin)'
                                        : $owner->fullName());
                                $type = $template->type instanceof TemplateType
                                    ? $template->type
                                    : TemplateType::tryFrom((string) $template->type);
                                $level = $template->level instanceof TemplateLevel
                                    ? $template->level
                                    : TemplateLevel::tryFrom((string) $template->level);
                            @endphp
                            <article class="templates-page__card" wire:key="template-card-{{ $template->id }}">
                                <div class="templates-page__card-head">
                                    <h2 class="templates-page__card-title">{{ $template->name }}</h2>
                                    @if ($template->is_default)
                                        <span class="templates-page__badge templates-page__badge--default">Default</span>
                                    @endif
                                </div>
                                <p class="templates-page__card-desc">
                                    {{ \Illuminate\Support\Str::limit((string) $template->desc, 160) }}
                                </p>
                                <dl class="templates-page__card-meta">
                                    <div>
                                        <dt>Owner</dt>
                                        <dd>{{ $ownerLabel }}</dd>
                                    </div>
                                    <div>
                                        <dt>Type</dt>
                                        <dd>{{ $type?->label() ?? ucfirst((string) $template->type) }}</dd>
                                    </div>
                                    <div>
                                        <dt>Level</dt>
                                        <dd>{{ $level?->label() ?? ucfirst((string) $template->level) }}</dd>
                                    </div>
                                    <div>
                                        <dt>Fields</dt>
                                        <dd>{{ (int) ($template->fields_count ?? 0) }}</dd>
                                    </div>
                                </dl>
                                <footer class="templates-page__card-footer">
                                    <button
                                        type="button"
                                        class="templates-page__edit-btn"
                                        x-bind:disabled="templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }}"
                                        x-on:click="openEditTemplateModalById({{ (int) $template->id }})"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                        </svg>
                                        <span class="tl-loading-busy-label" x-show="!(templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }})">Edit template</span>
                                        <span class="tl-loading-busy-label" x-show="templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }}" x-cloak>Loading…</span>
                                    </button>
                                </footer>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        @include('filament.admin.pages.partials.create-template-modal')
        <div wire:ignore>
            @include('filament.admin.pages.partials.edit-template-modal')
        </div>
    </div>
    </div>
</x-filament::page>
