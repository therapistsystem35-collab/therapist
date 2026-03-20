(function () {
    function initPreviewTemplatePage() {
        document.querySelectorAll('[data-nav-url]').forEach(function (button) {
            button.addEventListener('click', function () {
                var url = button.dataset.navUrl;

                if (url) {
                    window.location = url;
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPreviewTemplatePage);
    } else {
        initPreviewTemplatePage();
    }
})();
