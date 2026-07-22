<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/contact-submissions.css') }}" rel="stylesheet">
    @endpush

    <div
        class="contact-submissions-page"
        x-data="{
            detailsModalOpen: @entangle('showDetailsModal'),
            closeDetailsModal() {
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
                <a href="{{ $this->exportUrl }}" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit">
                    <x-physio.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Export CSV</span>
                </a>
            </x-slot:actions>
        </x-ui.admin-page-header>

        <section class="contact-submissions-page__panel" aria-label="Contact submissions">
            <div class="contact-submissions-page__toolbar" role="search" aria-label="Contact submission filters">
                <div class="contact-submissions-page__search-field">
                    <label for="contact-submissions-search">Search submissions</label>
                    <input
                        id="contact-submissions-search"
                        type="search"
                        placeholder="Name or email..."
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                <div class="contact-submissions-page__filter-field">
                    <label for="contact-submissions-enquiry-type">Enquiry type</label>
                    <select id="contact-submissions-enquiry-type" wire:model.live="enquiryType">
                        <option value="all">All enquiry types</option>
                        @foreach ($this->enquiryTypeOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="contact-submissions-page__date-presets" role="group" aria-label="Submitted date">
                    <span>Submitted</span>
                    @foreach (['all' => 'All time', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days'] as $value => $label)
                        <button
                            type="button"
                            class="{{ $datePreset === $value ? 'is-active' : '' }}"
                            wire:click="setDatePreset('{{ $value }}')"
                            wire:loading.attr="disabled"
                            wire:target="setDatePreset, applyFilters, clearDateRange"
                        >{{ $label }}</button>
                    @endforeach
                </div>

                <div class="contact-submissions-page__custom-range">
                    <label for="contact-submissions-date-from">Custom range</label>
                    <div>
                        <input id="contact-submissions-date-from" type="date" wire:model.live="dateFrom" aria-label="From date">
                        <span aria-hidden="true">to</span>
                        <input id="contact-submissions-date-to" type="date" wire:model.live="dateTo" aria-label="To date">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                            wire:click="applyFilters"
                            @disabled(! $this->canApplyCustomDateRange())
                            wire:loading.attr="disabled"
                            wire:target="applyFilters"
                        >Apply</button>
                        @if ($datePreset === 'custom')
                            <button type="button" class="contact-submissions-page__clear-range" wire:click="clearDateRange">Clear dates</button>
                        @endif
                    </div>
                </div>

                @if ($search !== '' || $enquiryType !== 'all' || $datePreset !== 'all')
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        wire:click="clearFilters"
                    >
                        <span class="pcd-btn__label">Clear filters</span>
                    </button>
                @endif
            </div>

            <p class="contact-submissions-page__summary" aria-live="polite">
                {{ number_format($submissions->total()) }}
                {{ \Illuminate\Support\Str::plural('submission', $submissions->total()) }}
                @if ($search !== '')
                    matching “{{ $search }}”
                @endif
                @if ($enquiryType !== 'all' || $datePreset !== 'all')
                    with active filters
                @endif
            </p>

            @if ($submissions->isEmpty())
                <div class="contact-submissions-page__empty">
                    <x-filament::icon icon="heroicon-o-inbox" aria-hidden="true" />
                    <p class="contact-submissions-page__empty-title">
                        {{ ($search !== '' || $enquiryType !== 'all' || $datePreset !== 'all') ? 'No submissions match your filters.' : 'No contact submissions yet.' }}
                    </p>
                    <p>New public contact enquiries will appear here.</p>
                </div>
            @else
                <div class="contact-submissions-page__table-wrap">
                    <table class="contact-submissions-page__table">
                        <thead>
                            <tr>
                                <th>Contact</th>
                                <th>Enquiry</th>
                                <th>Subject</th>
                                <th>Message</th>
                                <th>Request metadata</th>
                                <th>Submitted</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($submissions as $submission)
                                <tr wire:key="contact-submission-{{ $submission['id'] }}">
                                    <td>
                                        <strong>{{ $submission['name'] }}</strong>
                                        <a href="mailto:{{ $submission['email'] }}">{{ $submission['email'] }}</a>
                                        <span>{{ $submission['phone'] }}</span>
                                    </td>
                                    <td>
                                        <span class="contact-submissions-page__badge">{{ $submission['enquiry_type'] }}</span>
                                    </td>
                                    <td>{{ $submission['subject'] }}</td>
                                    <td class="contact-submissions-page__message-cell">
                                        <p>{{ $submission['message_preview'] }}</p>
                                    </td>
                                    <td class="contact-submissions-page__metadata">
                                        <span><strong>IP:</strong> {{ $submission['ip_address'] }}</span>
                                        <span
                                            @if ($submission['user_agent_is_truncated']) title="{{ $submission['user_agent'] }}" @endif
                                        ><strong>User agent:</strong> {{ $submission['user_agent_preview'] }}</span>
                                    </td>
                                    <td class="contact-submissions-page__submitted">{{ $submission['submitted_at'] }}</td>
                                    <td class="contact-submissions-page__actions">
                                        <button
                                            type="button"
                                            class="contact-submissions-page__view-button"
                                            wire:click="viewDetails({{ $submission['id'] }})"
                                            aria-label="View details for {{ $submission['name'] }}"
                                        >View Details</button>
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
