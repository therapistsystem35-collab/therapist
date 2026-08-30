/**
 * Therapist panel UI preferences (localStorage + cookies).
 * Keys: theralink.physio.* (localStorage), physio_* (cookies).
 */
(function (window) {
    'use strict';

    var COOKIE_MAX_AGE_SECONDS = 60 * 60 * 24 * 365;

    function getBool(key, defaultValue) {
        try {
            var stored = localStorage.getItem(key);
            if (stored === 'true') {
                return true;
            }
            if (stored === 'false') {
                return false;
            }
        } catch (e) {
            /* private mode / blocked storage */
        }

        return defaultValue === true;
    }

    function setBool(key, value) {
        try {
            localStorage.setItem(key, value ? 'true' : 'false');
        } catch (e) {
            /* private mode / blocked storage */
        }
    }

    function getCookie(name) {
        try {
            var parts = (';' + (document.cookie || '')).split(';');
            for (var i = 0; i < parts.length; i++) {
                var part = parts[i].trim();
                if (part.indexOf(name + '=') === 0) {
                    return decodeURIComponent(part.substring(name.length + 1));
                }
            }
        } catch (e) {
            /* ignore */
        }

        return null;
    }

    function setCookie(name, value) {
        try {
            document.cookie =
                name +
                '=' +
                encodeURIComponent(String(value)) +
                '; path=/; max-age=' +
                COOKIE_MAX_AGE_SECONDS +
                '; SameSite=Lax';
        } catch (e) {
            /* ignore */
        }
    }

    function getAllowed(name, allowed, defaultValue) {
        var value = getCookie(name);
        if (value && allowed.indexOf(value) !== -1) {
            return value;
        }

        return defaultValue;
    }

    window.theralinkPhysioUiPrefs = {
        KEYS: {
            infoOpen: 'theralink.physio.patientProfile.infoOpen',
            casesOpen: 'theralink.physio.patientProfile.casesOpen',
            caseDetailDischargeOpen: 'theralink.physio.caseDetail.dischargeOpen',
            caseDetailReferralOpen: 'theralink.physio.caseDetail.referralOpen',
            caseDetailSessionsOpen: 'theralink.physio.caseDetail.sessionsOpen',
            caseDetailTemplatesOpen: 'theralink.physio.caseDetail.templatesOpen',
            caseDetailDocumentsOpen: 'theralink.physio.caseDetail.documentsOpen',
            sessionPanelInfoOpen: 'theralink.physio.sessionPanel.infoOpen',
            sessionPanelExercisesOpen: 'theralink.physio.sessionPanel.exercisesOpen',
            calendarView: 'physio_calendar_view',
            defaultPeriod: 'physio_default_period',
        },
        CALENDAR_VIEWS: ['day', 'week', 'month'],
        PERIODS: ['weekly', 'monthly', 'yearly'],
        getBool: getBool,
        setBool: setBool,
        getCookie: getCookie,
        setCookie: setCookie,
        getAllowed: getAllowed,
    };
})(window);
