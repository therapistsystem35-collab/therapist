/**
 * window.theralinkCaptureCoordinates()
 *
 * One-shot browser location for the clinic map pin. The returned promise
 * always resolves and never rejects, so callers can clear busy state in one
 * place:
 *
 *   { ok: true, latitude: '33.8938000', longitude: '35.4781000', accuracy: 24 }
 *   { ok: false, reason: 'unsupported' | 'insecure' | 'denied' | 'unavailable' | 'timeout' }
 *
 * The Geolocation API timeout only starts once permission is granted, so a
 * prompt the user ignores would otherwise leave the promise pending forever.
 * The watchdog below covers that case.
 */
(function () {
    if (typeof window.theralinkCaptureCoordinates === 'function') {
        return;
    }

    var POSITION_TIMEOUT_MS = 15000;
    var WATCHDOG_MS = 25000;

    window.theralinkCaptureCoordinates = function () {
        return new Promise(function (resolve) {
            if (window.isSecureContext === false) {
                resolve({ ok: false, reason: 'insecure' });
                return;
            }

            if (! ('geolocation' in navigator) || typeof navigator.geolocation.getCurrentPosition !== 'function') {
                resolve({ ok: false, reason: 'unsupported' });
                return;
            }

            var settled = false;
            var settle = function (result) {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearTimeout(watchdog);
                resolve(result);
            };

            var watchdog = window.setTimeout(function () {
                settle({ ok: false, reason: 'timeout' });
            }, WATCHDOG_MS);

            try {
                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        var lat = Number(position && position.coords && position.coords.latitude);
                        var lng = Number(position && position.coords && position.coords.longitude);

                        if (! isFinite(lat) || ! isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) {
                            settle({ ok: false, reason: 'unavailable' });
                            return;
                        }

                        var accuracy = Number(position.coords.accuracy);

                        settle({
                            ok: true,
                            latitude: lat.toFixed(7),
                            longitude: lng.toFixed(7),
                            accuracy: isFinite(accuracy) ? Math.round(accuracy) : null,
                        });
                    },
                    function (error) {
                        var code = error && error.code;
                        var reason = code === 1 ? 'denied' : (code === 3 ? 'timeout' : 'unavailable');
                        settle({ ok: false, reason: reason });
                    },
                    { enableHighAccuracy: true, timeout: POSITION_TIMEOUT_MS, maximumAge: 0 }
                );
            } catch (e) {
                settle({ ok: false, reason: 'unsupported' });
            }
        });
    };
})();
