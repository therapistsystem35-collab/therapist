{{--
  The one upsell dialog for plan-locked nav items (sidebar and mobile More), rendered once in the
  persisted shell (shell-open). A plain left click on any a[data-plan-lock-dialog] (set from
  App\Filament\Physio\Concerns\LocksBehindPlanFeature) is caught here: the link does not navigate,
  the dialog fills from the link's data-plan-lock-title / -body / -chip and opens as a modal.
  Ctrl/middle click and no-JS still follow the link to the page's own lock screen.
  Alpine: window.theralinkPlanLockDialog (filament.physio.sidebar-store-script).
  Styles: public/css/filament/Physio/laralcn-sidebar.css (prefix tl-plan-lock-dialog).
--}}
<dialog id="tl-plan-lock-dialog" class="tl-plan-lock-dialog"
    aria-labelledby="tl-plan-lock-dialog-title" aria-describedby="tl-plan-lock-dialog-body"
    x-data="theralinkPlanLockDialog()"
    x-on:click.window="intercept($event)"
    x-on:click="closeOnBackdrop($event)"
    x-on:close="restoreFocus()"
    x-on:keydown.capture="ignoreRepeatedEnter($event)"
    x-on:livewire:navigating.window="close()">
    <button type="button" class="tl-plan-lock-dialog__close" aria-label="Close" x-on:click="close()">
        <x-filament::icon icon="heroicon-o-x-mark" class="tl-plan-lock-dialog__close-icon" />
    </button>

    <span class="tl-plan-lock-dialog__icon-wrap" aria-hidden="true">
        <x-filament::icon icon="heroicon-o-lock-closed" class="tl-plan-lock-dialog__icon" />
    </span>

    <p class="tl-plan-lock-dialog__chip" x-text="chip" data-plan-lock-dialog-chip></p>
    <h2 id="tl-plan-lock-dialog-title" class="tl-plan-lock-dialog__title" x-text="title"></h2>
    <p id="tl-plan-lock-dialog-body" class="tl-plan-lock-dialog__body" x-text="body" x-show="body !== ''"></p>

    <div class="tl-plan-lock-dialog__actions">
        <a href="{{ \App\Filament\Physio\Pages\Subscription::getUrl(panel: 'physio') }}" wire:navigate
            class="tl-plan-lock-dialog__primary" x-ref="primary" autofocus data-plan-lock-upgrade>
            <span>Upgrade plan</span>
            <x-filament::icon icon="heroicon-m-chevron-right" class="tl-plan-lock-dialog__primary-icon" />
        </a>
        <button type="button" class="tl-plan-lock-dialog__secondary" x-on:click="close()">Not now</button>
    </div>
</dialog>
