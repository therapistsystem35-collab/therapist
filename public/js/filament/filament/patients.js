(function () {
    var listenersAttached = false;

    function openModal(modal) {
        if (modal) {
            modal.style.display = 'flex';
        }
    }

    function closeModal(modal) {
        if (modal) {
            modal.style.display = 'none';
        }
    }

    function attachPatientsPageListeners() {
        if (listenersAttached) {
            return;
        }

        listenersAttached = true;

        document.addEventListener(
            'click',
            function (event) {
                var openTrigger = event.target.closest(
                    '#open-create-patient-btn, [data-open-create-patient-modal="true"]',
                );

                if (openTrigger) {
                    var createModal = document.getElementById('patient-create-modal');

                    if (createModal) {
                        event.preventDefault();
                        event.stopPropagation();
                        openModal(createModal);
                    }

                    return;
                }

                if (event.target.closest('#close-create-modal-btn')) {
                    closeModal(document.getElementById('patient-create-modal'));

                    return;
                }

                if (event.target.closest('#close-edit-modal-btn')) {
                    closeModal(document.getElementById('patient-edit-modal'));

                    return;
                }

                if (event.target.closest('#cancel-delete-btn')) {
                    closeModal(document.getElementById('patient-delete-modal'));

                    return;
                }

                if (event.target.closest('.edit-btn')) {
                    openModal(document.getElementById('patient-edit-modal'));
                    closeModal(document.getElementById('patient-delete-modal'));

                    return;
                }

                if (event.target.closest('.delete-btn')) {
                    openModal(document.getElementById('patient-delete-modal'));
                    closeModal(document.getElementById('patient-edit-modal'));

                    return;
                }

                var layout = document.querySelector('.physio-patients-layout');

                if (!layout) {
                    return;
                }

                if (event.target.closest('.row-action')) {
                    return;
                }

                var row = event.target.closest('.patient-row');

                if (row && layout.contains(row)) {
                    var profileUrl = row.dataset.profileUrl;

                    if (profileUrl) {
                        if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                            window.Livewire.navigate(profileUrl);
                        } else {
                            window.location = profileUrl;
                        }
                    }
                }
            },
            true,
        );

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' && event.key !== ' ') {
                return;
            }

            var layout = document.querySelector('.physio-patients-layout');

            if (!layout) {
                return;
            }

            var row = event.target.closest('.patient-row');

            if (!row || !layout.contains(row)) {
                return;
            }

            event.preventDefault();

            var profileUrl = row.dataset.profileUrl;

            if (profileUrl) {
                if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                    window.Livewire.navigate(profileUrl);
                } else {
                    window.location = profileUrl;
                }
            }
        });
    }

    function bootPatientsPage() {
        attachPatientsPageListeners();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootPatientsPage);
    } else {
        bootPatientsPage();
    }

    document.addEventListener('livewire:navigated', bootPatientsPage);

    document.addEventListener('livewire:init', function () {
        Livewire.on('close-create-patient-modal', function () {
            closeModal(document.getElementById('patient-create-modal'));
        });
    });
})();
