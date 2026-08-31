<x-confirm-modal
    title="Template assigned"
    subtitle="The template is ready."
    alpine-show="assignTemplateSuccessModalOpen"
    dialog-id="assign-template-success"
    variant="celebration"
>
    <p class="tm-confirm-text" x-show="assignTemplateSuccessContext === 'case'" x-cloak>
        Would you like to view the case templates now?
    </p>
    <p class="tm-confirm-text" x-show="assignTemplateSuccessContext === 'session'" x-cloak>
        Would you like to view the session templates now?
    </p>

    <x-slot:footer>
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="assignTemplateSuccessModalOpen = false"
        >
            No thank you
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-show="assignTemplateSuccessContext === 'case'"
            x-cloak
            x-on:click="assignTemplateSuccessModalOpen = false; $dispatch('scroll-to-case-templates')"
        >
            View it now
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-show="assignTemplateSuccessContext === 'session'"
            x-cloak
            x-on:click="assignTemplateSuccessModalOpen = false; $dispatch('scroll-to-session-templates')"
        >
            View it now
        </button>
    </x-slot:footer>
</x-confirm-modal>
