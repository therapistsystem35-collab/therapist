/* Blog — progressive enhancement only. Scrolls the active category into view in the phone scroller. */
(function () {
    'use strict';

    function centerActiveCategory() {
        var row = document.querySelector('.tl-blog-categories');
        var active = row && row.querySelector('[aria-current="page"]');
        if (!row || !active || row.scrollWidth <= row.clientWidth) {
            return;
        }
        var rowBox = row.getBoundingClientRect();
        var box = active.getBoundingClientRect();
        row.scrollLeft += box.left + box.width / 2 - (rowBox.left + rowBox.width / 2);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', centerActiveCategory);
    } else {
        centerActiveCategory();
    }
})();
