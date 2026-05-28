@php
    use App\Domains\Templates\Enums\TemplateLevel;
    use App\Domains\Templates\Enums\TemplateType;
    use App\Domains\Users\Enums\UserRole;
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/templates.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <div
        x-data="{
            createModalOpen: false,
            templateCreateSubmitting: false,
            isTherapistOwner() {
                return $wire.createData.owner_type === 'therapist';
            },
            closeCreateTemplateModal() {
                if (this.templateCreateSubmitting) return;
                this.createModalOpen = false;
                $wire.resetCreateForm();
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
        x-effect="document.body.style.overflow = createModalOpen ? 'hidden' : ''"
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
                                        wire:click="mountAction('editTemplate', { templateId: {{ $template->id }} })"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                        </svg>
                                        Edit template
                                    </button>
                                </footer>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        @include('filament.admin.pages.partials.create-template-modal')
    </div>
    </div>

    <x-filament-actions::modals />
</x-filament::page>
