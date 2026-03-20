(function () {
    function initTemplatesPage() {
        var searchInput = document.getElementById('template-search');
        var emptyState = document.getElementById('templates-empty-state');

        if (!searchInput || !emptyState) {
            return;
        }

        var cards = document.querySelectorAll('.template-library-card');
        var menuToggles = document.querySelectorAll('.menu-toggle');

        function closeMenus() {
            document.querySelectorAll('.action-menu.open').forEach(function (menu) {
                menu.classList.remove('open');

                var toggle = menu.querySelector('.menu-toggle');
                if (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                }
            });
        }

        function applySearch() {
            var query = (searchInput.value || '').trim().toLowerCase();
            var visibleCount = 0;

            cards.forEach(function (card) {
                var matches = !query || (card.dataset.search || '').toLowerCase().includes(query);
                card.hidden = !matches;

                if (matches) {
                    visibleCount += 1;
                }
            });

            emptyState.hidden = visibleCount > 0;
        }

        menuToggles.forEach(function (toggle) {
            toggle.addEventListener('click', function (event) {
                event.stopPropagation();

                var menu = toggle.closest('.action-menu');
                var isOpen = menu && menu.classList.contains('open');
                closeMenus();

                if (menu && !isOpen) {
                    menu.classList.add('open');
                    toggle.setAttribute('aria-expanded', 'true');
                }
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

        document.addEventListener('click', closeMenus);
        searchInput.addEventListener('input', applySearch);
        applySearch();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTemplatesPage);
    } else {
        initTemplatesPage();
    }
})();
