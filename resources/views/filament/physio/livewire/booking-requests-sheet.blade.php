<div class="brs" wire:poll.60s>
    <button type="button" class="appt-icon-btn brs__trigger" wire:click="openSheet" title="Booking requests" aria-label="Booking requests{{ $pendingCount > 0 ? ', '.$pendingCount.' waiting' : '' }}">
        <x-heroicon-o-inbox class="appt-icon appt-icon--sm" aria-hidden="true" />
        <span class="brs__trigger-label">Booking requests</span>
        @if ($pendingCount > 0)
            <span class="brs__badge" aria-hidden="true">{{ $pendingCount }}</span>
        @endif
    </button>

    @if ($open)
        <div class="brs__overlay" wire:click="closeSheet"></div>
        <aside class="brs__sheet" role="dialog" aria-modal="true" aria-labelledby="brs-title">
            <header class="brs__head">
                <h2 id="brs-title" class="brs__title">Booking requests</h2>
                <button type="button" class="brs__close" wire:click="closeSheet" aria-label="Close">&times;</button>
            </header>

            @if ($rows === [])
                <p class="brs__empty">No requests are waiting. New patients who ask for a time will show up here.</p>
            @else
                <div class="brs__bulk">
                    <button type="button" class="brs__link" wire:click="selectAll">Select all</button>
                    @if ($selected !== [])
                        <button type="button" class="brs__link" wire:click="clearSelection">Clear</button>
                        <button type="button" class="tm-btn tm-btn--danger brs__bulk-btn" wire:click="startBulkReject">Reject selected ({{ count($selected) }})</button>
                    @endif
                </div>

                <ul class="brs__list">
                    @foreach ($rows as $row)
                        <li class="brs__row @if ($row['conflict']) brs__row--conflict @endif" wire:key="brs-row-{{ $row['id'] }}">
                            <div class="brs__row-top">
                                <label class="brs__check">
                                    <input type="checkbox" wire:click="toggleSelected({{ $row['id'] }})" @checked(in_array($row['id'], $selected, true)) aria-label="Select {{ $row['name'] }}">
                                </label>
                                <div class="brs__who">
                                    <span class="brs__name">{{ $row['name'] }}</span>
                                    <span class="brs__tag @if ($row['returning']) brs__tag--returning @endif">{{ $row['typeLabel'] }}</span>
                                </div>
                                <span class="brs__left @if ($row['expiresSoon']) brs__left--soon @endif" title="Time left before this request expires">{{ $row['timeLeft'] }} left</span>
                            </div>

                            <p class="brs__when">{{ $row['dateLabel'] }} · {{ $row['timeLabel'] }} · {{ $row['duration'] }} min</p>
                            <p class="brs__meta">
                                {{ $row['locationName'] !== '' ? $row['locationName'] : 'Location removed' }}
                                @if ($row['locationDeleted']) <span class="brs__tag brs__tag--warn">Not available</span> @endif
                            </p>
                            <p class="brs__meta">
                                <span dir="ltr">{{ $row['phone'] }}</span>
                                @if ($row['strikes'] > 0) · <span class="brs__strikes">{{ $row['strikes'] }} {{ \Illuminate\Support\Str::plural('missed booking', $row['strikes']) }}</span> @endif
                            </p>

                            @if ($row['strikes'] > 0)
                                <button type="button" class="brs__link" wire:click="resetStrikes({{ $row['id'] }})">Reset no-shows</button>
                            @endif
                            <button type="button" class="brs__link" wire:click="startBlock({{ $row['id'] }})">Block this number</button>

                            @if ($row['ownerPatientName'])
                                <p class="brs__hint">This number belongs to your patient {{ $row['ownerPatientName'] }}.</p>
                            @elseif ($row['ownerHasAccount'])
                                <p class="brs__hint">This number already has a TheraLink account. When you accept, choose how to add this patient.</p>
                            @endif
                            @if ($row['unresolvable'])
                                <p class="brs__hint brs__hint--warn">The patient file picked for this request was removed. Link the phone owner or add a dependent, or reject.</p>
                            @endif
                            @if ($row['conflictText'])
                                <p class="brs__conflict" role="alert">{{ $row['conflictText'] }}</p>
                            @endif

                            @if ($row['sameTime'] > 0)
                                <p class="brs__hint">Same time: {{ $row['sameTime'] }} other {{ \Illuminate\Support\Str::plural('request', $row['sameTime']) }} at this location. Accepting one may fill the time for the others.</p>
                            @endif

                            {{-- Contact the patient from your own phone. TheraLink sends nothing (spec 10.7). --}}
                            @if ($row['whatsAppUrl'] || $row['callUrl'])
                                <div class="brs__contact">
                                    @if ($row['whatsAppUrl'])
                                        <a class="tm-btn brs__contact-btn" href="{{ $row['whatsAppUrl'] }}" target="_blank" rel="noopener noreferrer"><x-heroicon-o-chat-bubble-left-ellipsis class="brs__contact-icon" aria-hidden="true" />WhatsApp</a>
                                    @endif
                                    @if ($row['callUrl'])
                                        <a class="tm-btn brs__contact-btn" href="{{ $row['callUrl'] }}"><x-heroicon-o-phone class="brs__contact-icon" aria-hidden="true" />Call</a>
                                    @endif
                                </div>
                            @endif

                            <div class="brs__actions">
                                <button type="button" class="tm-btn tm-btn--primary" wire:click="startAccept({{ $row['id'] }})" @disabled(! $row['canAccept']) wire:loading.attr="disabled">Accept</button>
                                <button type="button" class="tm-btn tm-btn--cancel" wire:click="startReject({{ $row['id'] }})">Reject</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>
    @endif

    @if ($rejectOpen)
        <div class="brs__dialog-wrap" role="dialog" aria-modal="true" aria-labelledby="brs-reject-title">
            <div class="brs__dialog">
                <h3 id="brs-reject-title" class="brs__dialog-title">{{ count($rejectIds) > 1 ? 'Reject '.count($rejectIds).' requests' : 'Reject this request' }}</h3>
                <p class="brs__hint">The reason stays in your records. TheraLink does not message the patient: their booking link shows that the time was not confirmed.</p>
                @foreach ($rejectReasons as $reason)
                    <label class="brs__radio">
                        <input type="radio" wire:model.live="rejectReason" value="{{ $reason->value }}">
                        <span>{{ $reason->label() }}</span>
                    </label>
                @endforeach
                @if ($rejectReason === 'other')
                    <label class="brs__label" for="brs-reject-text">Reason (up to 200 characters)</label>
                    <textarea id="brs-reject-text" class="brs__textarea" rows="3" maxlength="200" wire:model="rejectText"></textarea>
                @endif
                @error('reason') <p class="brs__error">{{ $message }}</p> @enderror
                @error('reason_text') <p class="brs__error">{{ $message }}</p> @enderror
                <div class="brs__dialog-actions">
                    <button type="button" class="tm-btn tm-btn--cancel" wire:click="closeDialogs">Cancel</button>
                    <button type="button" class="tm-btn tm-btn--danger" wire:click="confirmReject" wire:loading.attr="disabled">Reject</button>
                </div>
            </div>
        </div>
    @endif

    @if ($acceptRow)
        <div class="brs__dialog-wrap" role="dialog" aria-modal="true" aria-labelledby="brs-accept-title">
            <div class="brs__dialog">
                <h3 id="brs-accept-title" class="brs__dialog-title">Add {{ $acceptRow['name'] }} as a patient</h3>
                <p class="brs__hint">
                    @if ($acceptRow['ownerPatientName'])
                        This number belongs to your patient {{ $acceptRow['ownerPatientName'] }}. TheraLink never creates a second account for one number.
                    @elseif ($acceptRow['ownerHasAccount'])
                        This number already has a TheraLink account. TheraLink never creates a second account for one number.
                    @else
                        Choose how to add this patient.
                    @endif
                </p>
                <label class="brs__radio">
                    <input type="radio" wire:model.live="acceptChoice" value="link_existing">
                    <span>Link to existing: use {{ $acceptRow['ownerPatientName'] ?: 'the account' }} as the patient</span>
                </label>
                <label class="brs__radio">
                    <input type="radio" wire:model.live="acceptChoice" value="create_dependent">
                    <span>Create as dependent: a new patient linked to {{ $acceptRow['ownerPatientName'] ?: 'the account' }} as guardian</span>
                </label>
                @if ($acceptChoice === 'create_dependent')
                    <label class="brs__label" for="brs-accept-rel">Relationship to the guardian</label>
                    <input id="brs-accept-rel" type="text" class="brs__input" wire:model="acceptRelationship" placeholder="mother, father, legal guardian" maxlength="40">
                @endif
                @if ($acceptRow['unresolvable'])
                    <label class="brs__label" for="brs-accept-name">Patient name</label>
                    <input id="brs-accept-name" type="text" class="brs__input" wire:model="acceptName" maxlength="100">
                @endif
                @error('accept') <p class="brs__error">{{ $message }}</p> @enderror
                @error('acceptChoice') <p class="brs__error">{{ $message }}</p> @enderror
                <div class="brs__dialog-actions">
                    <button type="button" class="tm-btn tm-btn--cancel" wire:click="closeDialogs">Cancel</button>
                    <button type="button" class="tm-btn tm-btn--primary" wire:click="confirmAccept" wire:loading.attr="disabled">Accept and book</button>
                </div>
            </div>
        </div>
    @endif

    @if ($blockId !== null)
        <div class="brs__dialog-wrap" role="dialog" aria-modal="true" aria-labelledby="brs-block-title">
            <div class="brs__dialog">
                <h3 id="brs-block-title" class="brs__dialog-title">Block this number from online booking?</h3>
                <p class="brs__hint">They will see "Online booking is not available for this number" and are never told why. You can still book them yourself. Their request here stays until you reject it.</p>
                <label class="brs__label" for="brs-block-note">Note for yourself (optional)</label>
                <input id="brs-block-note" type="text" class="brs__input" wire:model="blockNote" maxlength="200" placeholder="So you remember who this is">
                @error('note') <p class="brs__error">{{ $message }}</p> @enderror
                <div class="brs__dialog-actions">
                    <button type="button" class="tm-btn tm-btn--cancel" wire:click="closeDialogs">Cancel</button>
                    <button type="button" class="tm-btn tm-btn--danger" wire:click="confirmBlock" wire:loading.attr="disabled">Block number</button>
                </div>
            </div>
        </div>
    @endif
</div>
