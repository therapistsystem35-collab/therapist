(function () {
    'use strict';

    function format(value) {
        var text = String(value || '');

        if (!/[A-Za-z]/.test(text)) {
            return text;
        }

        return text.replace(/(^|[\s-'])([a-z])/g, function (_match, boundary, letter) {
            return boundary + letter.toUpperCase();
        });
    }

    function syncInput(element, value) {
        if (element.value === value) {
            return;
        }

        element.value = value;
        element.dispatchEvent(new Event('input', { bubbles: true }));
        element.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function register() {
        if (!window.Alpine) {
            return;
        }

        window.Alpine.data('nameCapitalize', function () {
            return {
                formatName: function (event) {
                    if (!event || !event.target) {
                        return;
                    }

                    syncInput(event.target, format(event.target.value));
                },
            };
        });

        window.Alpine.directive('name-capitalize', function (element, _directive, utilities) {
            var cleanup = utilities && typeof utilities.cleanup === 'function'
                ? utilities.cleanup
                : function () {};

            var handler = function () {
                syncInput(element, format(element.value));
            };

            element.addEventListener('blur', handler, true);
            cleanup(function () {
                element.removeEventListener('blur', handler, true);
            });
        });

        window.theralinkNameCapitalize = format;
    }

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }
}());
