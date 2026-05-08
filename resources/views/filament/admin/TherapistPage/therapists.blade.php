<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card therapists-page">
            <header class="therapists-page__header">
                <div>
                    <h1 class="therapists-page__title">Therapists</h1>
                    <p class="therapists-page__subtitle">
                        Manage therapist accounts, subscriptions, verification, and storage usage in one place.
                    </p>
                </div>
            </header>

            <section class="therapists-page__toolbar" aria-label="Therapist filters">
                <div class="therapists-page__filterbar">
                    <div class="therapists-page__filterbar-left" role="group" aria-label="Filter controls">
                        <div class="therapists-page__filter therapists-page__filterbar-search">
                            <label class="therapists-page__label" for="therapist-search">Search</label>
                            <input
                                id="therapist-search"
                                name="search"
                                type="search"
                                class="therapists-page__input"
                                placeholder="Search by name or email..."
                            />
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-status">Status</label>
                            <select id="filter-status" class="therapists-page__select">
                                <option>All account statuses</option>
                                <option>Active</option>
                                <option>Suspended</option>
                            </select>
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-subscription">Subscription</label>
                            <select id="filter-subscription" class="therapists-page__select">
                                <option>All plans</option>
                                @foreach (\App\Domains\Subscriptions\Enums\SubscriptionPlan::cases() as $subscriptionPlanCase)
                                    <option>{{ $subscriptionPlanCase->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="therapists-page__filterbar-right" aria-label="Top action">
                        <button class="therapists-page__primary-btn" type="button" onclick="openAddTherapist()">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 5v14"></path>
                                <path d="M5 12h14"></path>
                            </svg>
                            Add therapist
                        </button>
                    </div>
                </div>
            </section>

            <section class="therapists-page__table-scroller" aria-label="Therapists table">
                <div class="therapists-page__table-wrap">
                    <table class="therapists-page__table">
                        <thead>
                            <tr>
                                <th>Therapist Name</th>
                                <th>Phone Number</th>
                                <th>Email</th>
                                <th>Subscription Status</th>
                                <th>Patients Count</th>
                                <th>Storage Used</th>
                                <th>Account Status</th>
                                <th class="therapists-page__actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->therapists as $profile)
                                <tr>
                                    <td>
                                        <div class="therapists-page__name">
                                            <span class="therapists-page__avatar" aria-hidden="true">
                                                {{ strtoupper(substr($profile->user->name, 0, 2)) }}
                                            </span>
                                            <div class="therapists-page__name-meta">
                                                <p class="therapists-page__name-title">
                                                    <a href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => $profile->id]) }}"
                                                       class="therapists-page__name-link">
                                                        {{ $profile->user->name }}
                                                    </a>
                                                </p>
                                                <p class="therapists-page__name-sub">{{ $profile->type->value }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="therapists-page__phone">{{ $profile->phone }}</span></td>
                                    <td>{{ $profile->user->email }}</td>
                                    <td>
                                        @if ($profile->user->subscriptions->first())
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $profile->user->subscriptions->first()->status->value === 'active' ? 'success' : ($profile->user->subscriptions->first()->status->value === 'trial' ? 'neutral' : 'danger') }}">
                                                {{ ucfirst($profile->user->subscriptions->first()->status->value) }}
                                            </span>
                                        @else
                                            <span class="admin-dashboard__badge admin-dashboard__badge--neutral">None</span>
                                        @endif
                                    </td>
                                    <td><strong>{{ $profile->user->therapistPatients->count() }}</strong></td>
                                    <td>
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $profile->user->is_active ? 'success' : 'danger' }}">
                                            {{ $profile->user->is_active ? 'Active' : 'Suspended' }}
                                        </span>
                                    </td>
                                    <td class="therapists-page__actions-col">
                                        <div class="therapists-page__row-actions" role="group">
                                            <a class="therapists-page__action-btn"
                                               href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => $profile->id]) }}"
                                               aria-label="View">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                            </a>
                                            <button
                                                class="therapists-page__action-btn {{ $profile->user->is_active ? 'therapists-page__action-btn--danger' : '' }}"
                                                wire:click="toggleTherapistStatus({{ $profile->id }}, {{ $profile->user->is_active ? 'false' : 'true' }})"
                                                aria-label="{{ $profile->user->is_active ? 'Suspend' : 'Activate' }}">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M18.5 14.5V6.5a2 2 0 0 0-2-2h-9a2 2 0 0 0-2 2v8"/>
                                                    <path d="M6 14h12l-2 8H8l-2-8Z"/>
                                                </svg>
                                            </button>
                                            <button
                                                class="therapists-page__action-btn therapists-page__action-btn--danger"
                                                wire:click="deleteTherapist({{ $profile->id }})"
                                                wire:confirm="Are you sure you want to delete this therapist?"
                                                aria-label="Delete">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M3 6h18"/><path d="M8 6V4h8v2"/>
                                                    <path d="M6 6l1 16h10l1-16"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="text-align:center;padding:2rem;color:#9ca3af;">
                                        No therapists found.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </div>

    @include('filament.admin.TherapistPage.AddTherapist')

    <script>
        window.AT_PLAN_MONTHLY_PRICES_BY_ID = @json($this->planMonthlyPricesById);
    </script>
    <script src="{{ asset('js/filament/Therapist/AddTherapistJS.js') }}"></script>
</x-filament::page>
