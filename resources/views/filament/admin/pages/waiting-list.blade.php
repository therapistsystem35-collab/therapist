<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/waiting-list.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/waiting-list.css')) }}" rel="stylesheet">
    @endpush

    <div class="waiting-list-page">
        <x-ui.admin-page-header
            title="Waiting List"
            subtitle="People who joined the public homepage waitlist before launch."
        />

        <section class="waiting-list-page__panel" aria-label="Waiting list entries">
            <div class="waiting-list-page__toolbar" role="search" aria-label="Waiting list filters">
                <div class="waiting-list-page__toolbar-group">
                    <label for="waiting-list-search">Search</label>
                    <input
                        id="waiting-list-search"
                        type="search"
                        placeholder="Name, phone, or email…"
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                @if ($search !== '')
                    <div class="waiting-list-page__toolbar-group waiting-list-page__toolbar-group--actions">
                        <span class="waiting-list-page__toolbar-spacer" aria-hidden="true">&nbsp;</span>
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                            wire:click="clearSearch"
                        >
                            <span class="pcd-btn__label">Clear search</span>
                        </button>
                    </div>
                @endif
            </div>

            <p class="waiting-list-page__summary" aria-live="polite">
                {{ number_format($entries->total()) }}
                {{ \Illuminate\Support\Str::plural('entry', $entries->total()) }}
                @if ($search !== '')
                    matching “{{ $search }}”
                @endif
            </p>

            @if ($entries->isEmpty())
                <div class="waiting-list-page__empty">
                    <h3>No waitlist entries yet</h3>
                    <p>Submissions from the homepage form will appear here.</p>
                </div>
            @else
                <div class="waiting-list-page__table-wrap">
                    <table class="waiting-list-page__table">
                        <thead>
                            <tr>
                                <th scope="col">Full name</th>
                                <th scope="col">Phone</th>
                                <th scope="col">Email</th>
                                <th scope="col">Joined</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                <tr wire:key="waiting-list-{{ $entry->id }}">
                                    <td data-label="Full name">
                                        <strong>{{ $entry->full_name }}</strong>
                                    </td>
                                    <td data-label="Phone">{{ $entry->phone }}</td>
                                    <td data-label="Email">{{ $entry->email ?: '—' }}</td>
                                    <td data-label="Joined">
                                        {{ $entry->created_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($entries->hasPages())
                    <div class="waiting-list-page__pagination">
                        {{ $entries->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-filament::page>
