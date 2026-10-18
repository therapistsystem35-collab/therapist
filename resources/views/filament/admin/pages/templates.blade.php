@php
    use App\Domains\Templates\Enums\TemplateType;
    use App\Domains\Users\Enums\UserRole;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/templates.css') }}" rel="stylesheet">
    @endpush

    @include('components.survey-js-assets', ['lazy' => true])

    @php
        $templateRowsById = $this->templates
            ->mapWithKeys(static function (\App\Domains\Templates\Models\Template $template): array {
                $owner = $template->user;
                $isAdminOwner = $owner?->isAdmin() ?? (bool) $template->is_default;
                $type = $template->type instanceof \App\Domains\Templates\Enums\TemplateType
                    ? $template->type->value
                    : (string) $template->type;
                return [
                    (string) $template->id => [
                        'id' => (int) $template->id,
                        'owner_type' => $isAdminOwner ? 'admin' : 'therapist',
                        'therapist_user_id' => $isAdminOwner ? '' : (string) ($owner?->id ?? ''),
                        'name' => (string) $template->name,
                        'desc' => (string) $template->desc,
                        'type' => $type,
                        'applies_to_case' => (bool) $template->applies_to_case,
                        'applies_to_session' => (bool) $template->applies_to_session,
                        'is_default' => $isAdminOwner ? '1' : '0',
                    ],
                ];
            })
            ->all();
    @endphp
    <script
        type="application/json"
        id="admin-templates-rows-payload"
        wire:key="admin-templates-rows-{{ $this->templates->pluck('id')->join('-') }}-{{ $this->templates->count() }}"
    >@json($templateRowsById)</script>

    <div
        class="templates-page"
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
                applies_to_case: true,
                applies_to_session: false,
                is_default: '1',
            },
            templatesById: @js($templateRowsById),
            syncTemplatesById() {
                var el = document.getElementById('admin-templates-rows-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.templatesById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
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
                    applies_to_case: true,
                    applies_to_session: false,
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
                    applies_to_case: Boolean(row.applies_to_case ?? false),
                    applies_to_session: Boolean(row.applies_to_session ?? false),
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
            surveyAssetsLoading: false,
            async openCreateTemplateModal() {
                if (this.templateCreateSubmitting || this.surveyAssetsLoading) {
                    return;
                }

                this.surveyAssetsLoading = true;

                try {
                    if (typeof window.theralinkEnsureSurveyJsAssets === 'function') {
                        await window.theralinkEnsureSurveyJsAssets();
                    }

                    this.createModalOpen = true;
                } catch (error) {
                    console.error('[TheraLink] SurveyJS assets failed to load', error);
                } finally {
                    this.surveyAssetsLoading = false;
                }
            },
            submitCreateTemplate(formEl) {
                if (this.templateCreateSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                this.templateCreateSubmitting = true;
                const json = window.TheraLinkTemplateSurvey?.getDesignerJSON() || { pages: [{ name: 'page1', elements: [] }] };
                $wire
                    .createTemplateFromSurvey(json)
                    .finally(() => { this.templateCreateSubmitting = false; });
            },
        }"
        x-init="
            syncTemplatesById();
            const onTemplatesPayloadUpdated = () => syncTemplatesById();
            document.addEventListener('livewire:morph.updated', onTemplatesPayloadUpdated);
            document.addEventListener('livewire:navigated', onTemplatesPayloadUpdated);
        "
        x-on:close-create-template-modal.window="createModalOpen = false"
        x-on:close-edit-template-modal.window="closeEditTemplateModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen) ? 'hidden' : ''"
    >
            <x-ui.admin-page-header
                title="Templates"
                subtitle="Manage form templates for admin and therapist workflows."
            >
                <x-slot:actions>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-bind:disabled="surveyAssetsLoading"
                        x-on:click="openCreateTemplateModal()"
                    >
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label" x-text="surveyAssetsLoading ? 'Loading editor…' : 'Create template'"></span>
                    </button>
                </x-slot:actions>
            </x-ui.admin-page-header>

            <section class="templates-page__grid-section" aria-label="Template library">
                @if ($this->templates->isEmpty())
                    <x-ui.empty-state
                        title="No templates yet"
                        description="Click Create template to add the first form template."
                        icon="document-text"
                    />
                @else
                    <div class="templates-page__grid">
                        @foreach ($this->templates as $template)
                            @php
                                $owner = $template->user;
                                $ownerName = $owner?->fullName() ?? '';
                                $ownerLabel = $owner === null
                                    ? 'Unassigned'
                                    : ($owner->role === UserRole::Admin->value
                                        ? $ownerName.' (Admin)'
                                        : $ownerName);
                                $type = $template->type instanceof TemplateType
                                    ? $template->type
                                    : TemplateType::tryFrom((string) $template->type);
                                $appliesTo = collect([
                                    (bool) $template->applies_to_case ? 'Case' : null,
                                    (bool) $template->applies_to_session ? 'Session' : null,
                                ])->filter()->implode(', ');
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
                                        <dt>Applies to</dt>
                                        <dd>{{ $appliesTo !== '' ? $appliesTo : 'None' }}</dd>
                                    </div>
                                    <div>
                                        <dt>Fields</dt>
                                        <dd>{{ (int) ($template->fields_count ?? 0) }}</dd>
                                    </div>
                                </dl>
                                <footer class="templates-page__card-footer">
                                    <button
                                        type="button"
                                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact w-full!"
                                        x-bind:disabled="templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }}"
                                        x-on:click="openEditTemplateModalById({{ (int) $template->id }})"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" x-show="!(templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }})" aria-hidden="true" />
                                        <span class="pcd-btn__label" x-show="!(templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }})">Edit template</span>
                                        <span class="pcd-btn__label" x-show="templateEditSubmitting && editingTemplateIdLocal === {{ (int) $template->id }}" x-cloak>Loading…</span>
                                    </button>
                                </footer>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

        @include('filament.admin.pages.partials.create-template-modal')
        <div wire:ignore>
            @include('filament.admin.pages.partials.edit-template-modal')
        </div>
    </div>
</x-filament::page>
