(function () {
    function initPatientsPage() {
        var createModal = document.getElementById('patient-create-modal');
        var editModal = document.getElementById('patient-edit-modal');
        var deleteModal = document.getElementById('patient-delete-modal');
        var openCreateBtn = document.getElementById('open-create-patient-btn');
        var closeCreateBtn = document.getElementById('close-create-modal-btn');
        var closeEditBtn = document.getElementById('close-edit-modal-btn');
        var cancelDeleteBtn = document.getElementById('cancel-delete-btn');
        var searchInput = document.getElementById('patient-search');
        var statusFilter = document.getElementById('patient-status-filter');

        if (!searchInput || !statusFilter) {
            return;
        }

        var patientRows = document.querySelectorAll('.patient-row');
        var menuToggles = document.querySelectorAll('.menu-toggle');

        function applyFilters() {
            var searchValue = (searchInput.value || '').trim().toLowerCase();
            var statusValue = statusFilter.value || 'all';

            patientRows.forEach(function (row) {
                var rowSearch = (row.dataset.search || '').toLowerCase();
                var rowStatus = row.dataset.status || '';
                var matchesSearch = !searchValue || rowSearch.includes(searchValue);
                var matchesStatus = statusValue === 'all' || rowStatus === statusValue;

                row.style.display = matchesSearch && matchesStatus ? '' : 'none';
            });
        }

        function closeMenus() {
            document.querySelectorAll('.row-menu.open').forEach(function (menu) {
                menu.classList.remove('open');

                var toggle = menu.querySelector('.menu-toggle');
                if (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                }
            });
        }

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

        if (openCreateBtn) {
            openCreateBtn.addEventListener('click', function () {
                openModal(createModal);
            });
        }

        if (closeCreateBtn) {
            closeCreateBtn.addEventListener('click', function () {
                closeModal(createModal);
            });
        }

        document.querySelectorAll('.edit-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(editModal);
                closeModal(deleteModal);
            });
        });

        document.querySelectorAll('.delete-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(deleteModal);
                closeModal(editModal);
            });
        });

        if (closeEditBtn) {
            closeEditBtn.addEventListener('click', function () {
                closeModal(editModal);
            });
        }

        if (cancelDeleteBtn) {
            cancelDeleteBtn.addEventListener('click', function () {
                closeModal(deleteModal);
            });
        }

        patientRows.forEach(function (row) {
            row.addEventListener('click', function () {
                var profileUrl = row.dataset.profileUrl;

                if (profileUrl) {
                    window.location = profileUrl;
                }
            });

            row.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();

                    var profileUrl = row.dataset.profileUrl;
                    if (profileUrl) {
                        window.location = profileUrl;
                    }
                }
            });
        });

        document.querySelectorAll('.row-action').forEach(function (action) {
            action.addEventListener('click', function (event) {
                event.stopPropagation();
            });
        });

        document.querySelectorAll('[data-nav-url]').forEach(function (button) {
            button.addEventListener('click', function () {
                var url = button.dataset.navUrl;

                if (url) {
                    window.location = url;
                }
            });
        });

        menuToggles.forEach(function (toggle) {
            toggle.addEventListener('click', function (event) {
                event.stopPropagation();

                var menu = toggle.closest('.row-menu');
                var isOpen = menu && menu.classList.contains('open');
                closeMenus();

                if (menu && !isOpen) {
                    menu.classList.add('open');
                    toggle.setAttribute('aria-expanded', 'true');
                }
            });
        });

        document.addEventListener('click', closeMenus);
        searchInput.addEventListener('input', applyFilters);
        statusFilter.addEventListener('change', applyFilters);
        applyFilters();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPatientsPage);
    } else {
        initPatientsPage();
    }
})();
