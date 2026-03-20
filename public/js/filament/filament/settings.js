(function () {
    function initSettingsPage() {
        var tabs = document.querySelectorAll('.settings-tabs .tab');
        var sections = document.querySelectorAll('.settings-section');

        if (!tabs.length || !sections.length) {
            return;
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                var target = tab.getAttribute('data-tab');

                tabs.forEach(function (item) {
                    item.classList.remove('active');
                });

                tab.classList.add('active');

                sections.forEach(function (section) {
                    section.style.display = section.getAttribute('data-tab-section') === target ? '' : 'none';
                });
            });
        });

        document.querySelectorAll('.save-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                window.alert('Settings saved (UI only).');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSettingsPage);
    } else {
        initSettingsPage();
    }
})();
