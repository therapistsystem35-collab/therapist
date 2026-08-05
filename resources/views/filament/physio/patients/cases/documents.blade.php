<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $isCaseClosed = $case->status === 'closed';
@endphp

@push('styles')
<link rel="stylesheet"
  href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
@endpush

<div
    class="case-detail-page"
    x-data="{
        init() {
            if (@js($this->autoOpenUpload)) {
                const url = new URL(window.location.href);
                if (url.searchParams.has('action')) {
                    url.searchParams.delete('action');
                    window.history.replaceState({}, '', url.pathname + url.search);
                }
            }
        },
    }"
>
    <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

    @if ($isCaseClosed)
        @include('filament.physio.patients.partials.case-closed-notice')
    @endif

    <header class="pcd-page-header">
        <div>
            <h1 class="pcd-page-title text-xl! md:text-2xl!">Documents</h1>
            <p class="pcd-section__sub mt-1">Files attached to {{ $case->title ?? 'this case' }}</p>
        </div>

        <div class="pcd-header-actions">
            @unless ($isCaseClosed)
                <button
                    type="button"
                    wire:click="openDocumentUpload"
                    x-show="! $wire.showDocumentUpload"
                    x-cloak
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                >
                    <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Upload doc</span>
                </button>
            @endunless
        </div>
    </header>

    @include('filament.physio.patients.partials.case-documents-section', ['case' => $case])
</div>
</x-filament::page>
