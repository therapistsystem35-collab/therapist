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
            caseDetailActiveTab: 'theralink.physio.caseDetail.activeTab',
            caseDetailTemplatesOpen: 'theralink.physio.caseDetail.templatesOpen',
            caseDetailDocumentsOpen: 'theralink.physio.caseDetail.documentsOpen',
            caseDetailShowReferral: 'theralink.physio.caseDetail.showReferral',
            caseDetailShowPainProgression: 'theralink.physio.caseDetail.showPainProgression',
            sessionPanelInfoOpen: 'theralink.physio.sessionPanel.infoOpen',
            sessionPanelExercisesOpen: 'theralink.physio.sessionPanel.exercisesOpen',
            sessionPanelShowTreatment: 'theralink.physio.sessionPanel.showTreatment',
            sessionPanelShowExercises: 'theralink.physio.sessionPanel.showExercises',
            sessionPanelShowTemplates: 'theralink.physio.sessionPanel.showTemplates',
            calendarView: 'physio_calendar_view',
            defaultPeriod: 'physio_default_period',
        },
        /** Dispatched when case-detail layout visibility toggles change (localStorage). */
        LAYOUT_CHANGED_EVENT: 'theralink-case-layout-changed',
        CALENDAR_VIEWS: ['day', 'week', 'month'],
        PERIODS: ['weekly', 'monthly', 'yearly'],
        getBool: getBool,
        setBool: setBool,
        getCookie: getCookie,
        setCookie: setCookie,
        getAllowed: getAllowed,
        readCaseLayoutVisibility: function () {
            return {
                showReferral: getBool(this.KEYS.caseDetailShowReferral, true),
                showPainProgression: getBool(this.KEYS.caseDetailShowPainProgression, true),
                showTreatment: getBool(this.KEYS.sessionPanelShowTreatment, true),
                showExercises: getBool(this.KEYS.sessionPanelShowExercises, true),
                showTemplates: getBool(this.KEYS.sessionPanelShowTemplates, true),
            };
        },
        broadcastCaseLayoutVisibility: function (detail) {
            try {
                window.dispatchEvent(
                    new CustomEvent(this.LAYOUT_CHANGED_EVENT, {
                        detail: detail || this.readCaseLayoutVisibility(),
                    })
                );
            } catch (e) {
                /* ignore */
            }
        },
    };
})(window);
