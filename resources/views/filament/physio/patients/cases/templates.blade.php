<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $isCaseClosed = $case->status === 'closed';
@endphp
@push('styles')
<link rel="stylesheet"
  href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/form-modal.css') }}?v={{ filemtime(public_path('css/filament/form-modal.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/assigned-templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/assigned-templates.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}">
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
@endpush

@include('filament.physio.patients.partials.fill-template-modal-store')

<div
    class="case-detail-page"
    x-data="{
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        removeAssignedTemplateModalOpen: false,
        removeAssignedTemplateSubmitting: false,
        init() {
            if (@js($this->autoOpenAssign)) {
                this.assignTemplateModalOpen = true;
                this.$wire.openAssignTemplateModal();
                const url = new URL(window.location.href);
                if (url.searchParams.has('action')) {
                    url.searchParams.delete('action');
                    window.history.replaceState({}, '', url.pathname + url.search);
                }
            }
        },
    }"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false"
    x-on:open-remove-assigned-template-modal.window="removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false"
    x-on:open-fill-template-modal.window="$nextTick(() => { $store.fillTemplateModal.open = true })"
    x-on:close-fill-template-modal.window="$store.fillTemplateModal.open = false"
    x-effect="document.body.style.overflow = (assignTemplateModalOpen || removeAssignedTemplateModalOpen || ($store.fillTemplateModal && $store.fillTemplateModal.open)) ? 'hidden' : ''"
>
    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

    @if ($isCaseClosed)
        @include('filament.physio.patients.partials.case-closed-notice')
    @endif

    <header class="pcd-page-header">
        <div>
            <h1 class="pcd-page-title text-xl! md:text-2xl!">Templates</h1>
            <p class="pcd-section__sub mt-1">Assessments linked to {{ $case->title ?? 'this case' }}</p>
        </div>

        <div class="pcd-header-actions">
            @unless ($isCaseClosed)
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    x-on:click="assignTemplateModalOpen = true; $wire.openAssignTemplateModal()"
                >
                    <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Assign template</span>
                </button>
            @endunless
        </div>
    </header>

    @include('filament.physio.patients.partials.assigned-templates-section', [
        'case' => $case,
        'pageMode' => true,
    ])

    @if ($fillingEntryId)
        @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
    @endif
</div>
</x-filament::page>
