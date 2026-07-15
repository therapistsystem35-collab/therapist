(function () {
    function initNotificationsPage() {
        var filters = document.querySelectorAll('.notification-filters .filter');
        var items = document.querySelectorAll('.notification-item');
        var markAllBtn = document.querySelector('.mark-all-btn');
        var emptyState = document.getElementById('emptyState');

        if (!filters.length || !emptyState) {
            return;
        }

        function applyFilter(type) {
            var visibleCount = 0;

            items.forEach(function (item) {
                var itemType = item.getAttribute('data-type');
                var isUnread = item.classList.contains('unread');
                var show = false;

                if (type === 'all') {
                    show = true;
                } else if (type === 'unread') {
                    show = isUnread;
                } else {
                    show = itemType === type;
                }

                item.style.display = show ? '' : 'none';

                if (show) {
                    visibleCount += 1;
                }
            });

            emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
        }

        filters.forEach(function (filter) {
            filter.addEventListener('click', function () {
                var type = filter.getAttribute('data-filter');

                filters.forEach(function (item) {
                    item.classList.remove('active');
                });

                filter.classList.add('active');
                applyFilter(type);
            });
        });

        if (markAllBtn) {
            markAllBtn.addEventListener('click', function () {
                items.forEach(function (item) {
                    item.classList.remove('unread');
                    item.setAttribute('data-read', 'true');
                });

                var allFilter = document.querySelector('.notification-filters .filter[data-filter="all"]');
                if (allFilter) {
                    filters.forEach(function (item) {
                        item.classList.remove('active');
                    });

                    allFilter.classList.add('active');
                }

                applyFilter('all');
            });
        }

        applyFilter('all');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initNotificationsPage);
    } else {
        initNotificationsPage();
    }
})();
