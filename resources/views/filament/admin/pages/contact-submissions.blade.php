<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/contact-submissions.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/contact-submissions.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="contact-submissions-page"
        x-data="{
            detailsModalOpen: @entangle('showDetailsModal'),
            contactDeleteSubmitting: false,
            closeDetailsModal() {
                if (this.contactDeleteSubmitting) return;
                this.detailsModalOpen = false;
                $wire.closeDetails();
            },
        }"
        x-effect="document.body.style.overflow = detailsModalOpen ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Contact Submissions"
            subtitle="Review enquiries received through the public contact form."
        >
            <x-slot:actions>
                <x-physio.export-form
                    route="filament.admin.exports.contact-submissions"
                    :fields="array_filter([
                        'search' => trim($this->search) !== '' ? trim($this->search) : null,
                        'date_preset' => $this->datePreset !== 'all' ? $this->datePreset : null,
                        'date_from' => $this->datePreset === 'custom' ? $this->appliedDateFrom : null,
                        'date_to' => $this->datePreset === 'custom' ? $this->appliedDateTo : null,
                        'enquiry_type' => \App\Domains\PublicIntake\Submissions\Enums\ContactEnquiryType::tryFrom($this->enquiryType)?->value,
                    ])"
                    icon-component="physio.icon"
                    label="Export CSV"
                />
            </x-slot:actions>
        </x-ui.admin-page-header>

        <section class="contact-submissions-page__panel" aria-label="Contact submissions">
            <div class="contact-submissions-page__toolbar" role="search" aria-label="Contact submission filters">
                <div class="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--search">
                    <label for="contact-submissions-search">Search submissions</label>
                    <input
                        id="contact-submissions-search"
                        type="search"
                        placeholder="Name or email..."
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                <div class="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--filter">
                    <label for="contact-submissions-enquiry-type">Enquiry type</label>
                    <select id="contact-submissions-enquiry-type" wire:model.live="enquiryType">
                        <option value="all">All enquiry types</option>
                        @foreach ($this->enquiryTypeOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--filter">
                    <label for="contact-submissions-date-preset">Submitted</label>
                    <select id="contact-submissions-date-preset" wire:model.live="datePreset">
                        <option value="all">All time</option>
                        <option value="last_7">Last 7 days</option>
                        <option value="last_30">Last 30 days</option>
                        <option value="last_90">Last 90 days</option>
                        <option value="custom">Custom range</option>
                    </select>
                </div>

                @if ($datePreset === 'custom')
                    <div class="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--range">
                        <label for="contact-submissions-date-from">Custom range</label>
                        <div class="contact-submissions-page__range-controls">
                            <input id="contact-submissions-date-from" type="date" wire:model.live="dateFrom" aria-label="From date">
                            <span class="contact-submissions-page__range-separator" aria-hidden="true">to</span>
                            <input id="contact-submissions-date-to" type="date" wire:model.live="dateTo" aria-label="To date">
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit contact-submissions-page__apply-btn"
                                wire:click="applyFilters"
                                @disabled(! $this->canApplyCustomDateRange())
                                wire:loading.attr="disabled"
                                wire:target="applyFilters"
                            >Apply</button>
                            <button type="button" class="contact-submissions-page__clear-range" wire:click="clearDateRange">Clear dates</button>
                        </div>
                    </div>
                @endif

                @if ($this->hasActiveFilters())
                    <div class="contact-submissions-page__toolbar-group contact-submissions-page__toolbar-group--actions">
                        <span class="contact-submissions-page__toolbar-spacer" aria-hidden="true">&nbsp;</span>
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit contact-submissions-page__clear-filters-btn"
                            wire:click="clearFilters"
                        >
                            <span class="pcd-btn__label">Clear filters</span>
                        </button>
                    </div>
                @endif
            </div>

            <p class="contact-submissions-page__summary" aria-live="polite">
                {{ number_format($submissions->total()) }}
                {{ \Illuminate\Support\Str::plural('submission', $submissions->total()) }}
                @if ($search !== '')
                    matching “{{ $search }}”
                @endif
                @if ($enquiryType !== 'all' || $this->hasActiveDateFilter())
                    with active filters
                @endif
            </p>

            @if ($submissions->isEmpty())
                <x-ui.empty-state
                    :title="$this->hasActiveFilters() ? 'No submissions match your filters' : 'No contact submissions yet'"
                    :description="$this->hasActiveFilters() ? 'Try adjusting your search or filters.' : 'New public contact enquiries will appear here.'"
                    icon="inbox"
                />
            @else
                <div class="contact-submissions-page__table-wrap">
                    <table class="contact-submissions-page__table">
                        <thead>
                            <tr>
                                <th>Contact</th>
                                <th>Enquiry</th>
                                <th>Subject</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($submissions as $submission)
                                <tr wire:key="contact-submission-{{ $submission['id'] }}">
                                    <td data-label="Contact">
                                        <strong class="contact-submissions-page__contact-name">{{ $submission['name'] }}</strong>
                                    </td>
                                    <td data-label="Enquiry">
                                        <span @class([
                                            'contact-submissions-page__badge',
                                            'contact-submissions-page__badge--' . $submission['enquiry_type_badge_variant'],
                                        ])>{{ $submission['enquiry_type'] }}</span>
                                    </td>
                                    <td data-label="Subject">
                                        <span class="contact-submissions-page__subject">{{ $submission['subject'] }}</span>
                                    </td>
                                    <td class="contact-submissions-page__actions" data-label="Actions">
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                            wire:click="viewDetails({{ $submission['id'] }})"
                                            aria-label="View details for {{ $submission['name'] }}"
                                        >
                                            <span class="pcd-btn__label">View Details</span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($submissions->hasPages())
                    <div class="contact-submissions-page__pagination">
                        {{ $submissions->links() }}
                    </div>
                @endif
            @endif
        </section>

        @include('filament.admin.pages.partials.view-contact-submission-modal')
    </div>
</x-filament::page>
