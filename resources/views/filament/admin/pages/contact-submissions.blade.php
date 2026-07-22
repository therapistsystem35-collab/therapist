<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/contact-submissions.css') }}" rel="stylesheet">
    @endpush

    <div class="contact-submissions-page">
        <x-ui.admin-page-header
            title="Contact Submissions"
            subtitle="Review enquiries received through the public contact form."
        />

        <section class="contact-submissions-page__panel" aria-label="Contact submissions">
            <div class="contact-submissions-page__toolbar" role="search">
                <div class="contact-submissions-page__search-field">
                    <label for="contact-submissions-search">Search submissions</label>
                    <input
                        id="contact-submissions-search"
                        type="search"
                        placeholder="Name or email..."
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                @if ($search !== '')
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        wire:click="clearSearch"
                    >
                        <span class="pcd-btn__label">Clear search</span>
                    </button>
                @endif
            </div>

            <p class="contact-submissions-page__summary" aria-live="polite">
                {{ number_format($submissions->total()) }}
                {{ \Illuminate\Support\Str::plural('submission', $submissions->total()) }}
                @if ($search !== '')
                    matching “{{ $search }}”
                @endif
            </p>

            @if ($submissions->isEmpty())
                <div class="contact-submissions-page__empty">
                    <x-filament::icon icon="heroicon-o-inbox" aria-hidden="true" />
                    <p class="contact-submissions-page__empty-title">
                        {{ $search !== '' ? 'No submissions match your search.' : 'No contact submissions yet.' }}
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
                                        @if ($submission['message_is_truncated'])
                                            <details>
                                                <summary>{{ $submission['message_preview'] }}</summary>
                                                <p>{{ $submission['message'] }}</p>
                                            </details>
                                        @else
                                            <p>{{ $submission['message'] }}</p>
                                        @endif
                                    </td>
                                    <td class="contact-submissions-page__metadata">
                                        <span><strong>IP:</strong> {{ $submission['ip_address'] }}</span>
                                        <span
                                            @if ($submission['user_agent_is_truncated']) title="{{ $submission['user_agent'] }}" @endif
                                        ><strong>User agent:</strong> {{ $submission['user_agent_preview'] }}</span>
                                    </td>
                                    <td class="contact-submissions-page__submitted">{{ $submission['submitted_at'] }}</td>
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
    </div>
</x-filament::page>
