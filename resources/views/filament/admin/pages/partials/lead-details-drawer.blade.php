{{--
    Lead details as a right-side drawer (a full-height sheet on phones). Teleported to <body> because
    main.fi-main is a size container, which would otherwise become the drawer's containing block.
    Every value comes from the server-built rows payload and is written with x-text; links come only
    from the payload URLs built by TherapistLeadContactLinks.
--}}
<template x-teleport="body">
    <div
        class="leads-page__drawer"
        x-show="detailsModalOpen"
        x-cloak
        x-transition:enter="leads-page__drawer--animating"
        x-transition:enter-start="leads-page__drawer--hidden"
        x-transition:enter-end=""
        x-transition:leave="leads-page__drawer--animating"
        x-transition:leave-start=""
        x-transition:leave-end="leads-page__drawer--hidden"
        x-on:keydown.escape.window="detailsModalOpen && closeDetailsModal()"
    >
        <div class="leads-page__drawer-backdrop" x-on:click="closeDetailsModal()" aria-hidden="true"></div>

        <section
            class="leads-page__drawer-panel"
            role="dialog"
            aria-modal="true"
            aria-labelledby="lead-details-title"
            x-trap.noscroll="detailsModalOpen"
        >
            <header class="leads-page__drawer-header">
                <div class="leads-page__drawer-heading">
                    <h2 id="lead-details-title" class="leads-page__drawer-title" x-text="viewingLead?.name || 'Lead details'">Lead details</h2>
                    <p class="leads-page__drawer-meta" x-show="viewingLead?.details?.meta_line" x-text="viewingLead?.details?.meta_line"></p>
                    <div class="leads-page__drawer-badges">
                        <span
                            class="leads-page__badge"
                            x-bind:class="'leads-page__badge--' + (viewingLead?.details?.status_variant || 'muted')"
                            x-text="viewingLead?.details?.status_label"
                        ></span>
                        <span
                            class="leads-page__badge leads-page__badge--source"
                            x-show="viewingLead?.details?.source_label"
                            x-text="viewingLead?.details?.source_label"
                        ></span>
                    </div>
                </div>
                <button type="button" class="leads-page__drawer-close" x-on:click="closeDetailsModal()" aria-label="Close lead details">
                    <x-heroicon-o-x-mark class="leads-page__drawer-close-icon" aria-hidden="true" />
                </button>
            </header>

            <div class="leads-page__drawer-body">
                <div
                    class="leads-page__quick-actions"
                    x-show="viewingLead?.details?.whatsapp_url || viewingLead?.details?.instagram_url || viewingLead?.details?.email_url || viewingLead?.details?.website_url || viewingLead?.details?.tel_url"
                    role="group"
                    aria-label="Contact this lead"
                >
                    <a
                        class="leads-page__quick-action leads-page__quick-action--whatsapp"
                        x-show="viewingLead?.details?.whatsapp_url"
                        x-bind:href="viewingLead?.details?.whatsapp_url || null"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <x-heroicon-o-chat-bubble-left-right class="leads-page__quick-action-icon" aria-hidden="true" />
                        <span>WhatsApp</span>
                        <span class="leads-page__sr-only">(opens in a new tab)</span>
                    </a>
                    <a
                        class="leads-page__quick-action"
                        x-show="viewingLead?.details?.instagram_url"
                        x-bind:href="viewingLead?.details?.instagram_url || null"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <x-heroicon-o-camera class="leads-page__quick-action-icon" aria-hidden="true" />
                        <span>Instagram</span>
                        <span class="leads-page__sr-only">(opens in a new tab)</span>
                    </a>
                    <a
                        class="leads-page__quick-action"
                        x-show="viewingLead?.details?.email_url"
                        x-bind:href="viewingLead?.details?.email_url || null"
                    >
                        <x-heroicon-o-envelope class="leads-page__quick-action-icon" aria-hidden="true" />
                        <span>Email</span>
                    </a>
                    <a
                        class="leads-page__quick-action"
                        x-show="viewingLead?.details?.website_url"
                        x-bind:href="viewingLead?.details?.website_url || null"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <x-heroicon-o-globe-alt class="leads-page__quick-action-icon" aria-hidden="true" />
                        <span>Website</span>
                        <span class="leads-page__sr-only">(opens in a new tab)</span>
                    </a>
                    <a
                        class="leads-page__quick-action"
                        x-show="viewingLead?.details?.tel_url"
                        x-bind:href="viewingLead?.details?.tel_url || null"
                    >
                        <x-heroicon-o-phone class="leads-page__quick-action-icon" aria-hidden="true" />
                        <span>Call</span>
                    </a>
                </div>

                <dl class="leads-page__dl">
                    <div x-show="viewingLead?.details?.phone_display">
                        <dt>Phone</dt>
                        <dd class="leads-page__dl-number" x-text="viewingLead?.details?.phone_display"></dd>
                    </div>
                    <div x-show="viewingLead?.instagram_handle">
                        <dt>Instagram</dt>
                        <dd x-text="viewingLead?.instagram_handle ? '@' + viewingLead.instagram_handle : ''"></dd>
                    </div>
                    <div x-show="viewingLead?.email">
                        <dt>Email</dt>
                        <dd x-text="viewingLead?.email"></dd>
                    </div>
                    <div x-show="viewingLead?.website">
                        <dt>Website</dt>
                        <dd x-text="viewingLead?.website"></dd>
                    </div>
                    <div x-show="viewingLead?.details?.follow_up_display">
                        <dt>Follow-up</dt>
                        <dd>
                            <span class="leads-page__dl-number" x-text="viewingLead?.details?.follow_up_display"></span>
                            <span class="leads-page__overdue-tag" x-show="viewingLead?.details?.is_overdue">Overdue</span>
                        </dd>
                    </div>
                    <div x-show="viewingLead?.details?.last_contacted_display">
                        <dt>Last contacted</dt>
                        <dd class="leads-page__dl-number" x-text="viewingLead?.details?.last_contacted_display"></dd>
                    </div>
                    <div x-show="viewingLead?.details?.found_display">
                        <dt>Found</dt>
                        <dd class="leads-page__dl-number" x-text="viewingLead?.details?.found_display"></dd>
                    </div>
                    <div x-show="viewingLead?.details?.followers_display">
                        <dt>Followers</dt>
                        <dd class="leads-page__dl-number" x-text="viewingLead?.details?.followers_display"></dd>
                    </div>
                </dl>

                <section class="leads-page__drawer-section" aria-labelledby="lead-details-notes-title">
                    <h3 id="lead-details-notes-title" class="leads-page__drawer-section-title">Notes</h3>
                    <p class="leads-page__drawer-notes" x-show="viewingLead?.notes" x-text="viewingLead?.notes"></p>
                    <p class="leads-page__drawer-empty" x-show="!viewingLead?.notes">No notes yet.</p>
                </section>

                <div class="leads-page__drawer-record">
                    <p x-show="viewingLead?.details?.missing_display" x-text="viewingLead?.details?.missing_display"></p>
                    <p x-show="viewingLead?.details?.record_line" x-text="viewingLead?.details?.record_line"></p>
                    <p x-show="viewingLead?.details?.linked_account" x-text="viewingLead?.details?.linked_account"></p>
                </div>
            </div>

            <footer class="leads-page__drawer-footer">
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeDetailsModal()">Close</button>
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="editFromDetails()">
                    <x-heroicon-o-pencil class="leads-page__drawer-btn-icon" aria-hidden="true" />
                    Edit lead
                </button>
            </footer>
        </section>
    </div>
</template>
