/**
 * Shared exercise card-library helpers for Admin + Physio Alpine pages.
 * Panel entrypoints keep global names (adminExercisesPage / physioExercisesPage).
 */
(function (window) {
    'use strict';

    function titleCaseUnderscore(value) {
        if (value === null || value === undefined) {
            return '';
        }

        var text = String(value).trim();
        if (text === '') {
            return '';
        }

        return text
            .split('_')
            .map(function (part) {
                return part.charAt(0).toUpperCase() + part.slice(1);
            })
            .join(' ');
    }

    function formatBodyAreaLabel(value) {
        if (value === null || value === undefined) {
            return '';
        }

        var text = String(value).trim();
        if (text === '') {
            return '';
        }

        if (text === 'jaw_tmj') {
            return 'Jaw / TMJ';
        }

        return titleCaseUnderscore(text);
    }

    function formatTargetMuscleLabel(value) {
        return titleCaseUnderscore(value);
    }

    function formatDifficultyLabel(value) {
        return titleCaseUnderscore(value);
    }

    function formatCount(n) {
        try {
            return new Intl.NumberFormat().format(Number(n) || 0);
        } catch (e) {
            return String(Number(n) || 0);
        }
    }

    function jsonFetchHeaders() {
        var csrf = document.querySelector('meta[name="csrf-token"]');
        var headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (csrf && csrf.getAttribute('content')) {
            headers['X-CSRF-TOKEN'] = csrf.getAttribute('content');
        }

        return headers;
    }

    /**
     * @param {object} config
     * @param {list} config.initialRows
     * @param {object} config.initialMeta
     * @param {string} config.libraryJsonUrl
     * @param {(self: object, page: number, extras?: object) => string} config.buildQueryUrl
     * @param {(self: object, stats: object) => void} [config.applyStats]
     * @param {(self: object, filterOptions: object) => void} [config.applyFilterOptions]
     * @param {(self: object) => boolean} [config.shouldGuardEmptyReplace]
     * @param {boolean} [config.pinSort]
     * @param {string} [config.loadingKey] default libraryLoading
     * @param {number} [config.filterDebounceMs] default 350
     */
    function createExerciseLibraryList(config) {
        config = config || {};
        var loadingKey = config.loadingKey || 'libraryLoading';
        var pinSort = !!config.pinSort;
        var debounceMs = typeof config.filterDebounceMs === 'number' ? config.filterDebounceMs : 350;

        return {
            exercises: Array.isArray(config.initialRows) ? config.initialRows : [],
            meta: config.initialMeta && typeof config.initialMeta === 'object'
                ? config.initialMeta
                : {
                      current_page: 1,
                      last_page: 1,
                      per_page: 36,
                      total: 0,
                      has_more: false,
                  },
            libraryJsonUrl: config.libraryJsonUrl || '',
            libraryFetchSeq: 0,
            _filterTimer: null,
            loadingMore: false,
            [loadingKey]: false,

            formatBodyAreaLabel: formatBodyAreaLabel,
            formatTargetMuscleLabel: formatTargetMuscleLabel,
            formatDifficultyLabel: formatDifficultyLabel,
            formatCount: formatCount,

            sortExercisesByName() {
                this.exercises = this.exercises || [];
            },

            scheduleLibraryRefetch() {
                var self = this;
                if (this._filterTimer) {
                    clearTimeout(this._filterTimer);
                }
                this._filterTimer = setTimeout(function () {
                    self.refetchLibrary(false);
                }, debounceMs);
            },

            buildLibraryQueryUrl(page, extras) {
                if (typeof config.buildQueryUrl === 'function') {
                    return config.buildQueryUrl(this, page, extras || {});
                }

                return this.libraryJsonUrl;
            },

            applyLibraryFetchResult(result, append) {
                if (!result || typeof result !== 'object') {
                    return false;
                }

                var rows = Array.isArray(result.data)
                    ? result.data
                    : Array.isArray(result.exercises)
                      ? result.exercises
                      : Array.isArray(result)
                        ? result
                        : [];

                if (
                    !append &&
                    rows.length === 0 &&
                    Array.isArray(this.exercises) &&
                    this.exercises.length > 0 &&
                    typeof config.shouldGuardEmptyReplace === 'function' &&
                    config.shouldGuardEmptyReplace(this)
                ) {
                    if (result.stats && typeof result.stats === 'object' && typeof config.applyStats === 'function') {
                        config.applyStats(this, result.stats);
                    }

                    return false;
                }

                var previousScrollY = append ? window.scrollY : null;
                if (append) {
                    this.exercises = (this.exercises || []).concat(rows);
                } else {
                    this.exercises = rows;
                }
                if (append && previousScrollY !== null) {
                    requestAnimationFrame(function () {
                        if (window.scrollY !== previousScrollY) {
                            window.scrollTo({ top: previousScrollY, left: window.scrollX, behavior: 'auto' });
                        }
                    });
                }

                if (result.meta && typeof result.meta === 'object') {
                    this.meta = {
                        current_page: Number(result.meta.current_page) || 1,
                        last_page: Number(result.meta.last_page) || 1,
                        per_page: Number(result.meta.per_page) || 36,
                        total: Number(result.meta.total) || 0,
                        has_more: !!result.meta.has_more,
                    };
                }

                if (result.stats && typeof result.stats === 'object' && typeof config.applyStats === 'function') {
                    config.applyStats(this, result.stats);
                }

                if (
                    result.filterOptions &&
                    typeof result.filterOptions === 'object' &&
                    typeof config.applyFilterOptions === 'function'
                ) {
                    config.applyFilterOptions(this, result.filterOptions);
                }

                return true;
            },

            async refetchLibrary(append, extras) {
                if (!this.libraryJsonUrl) {
                    return;
                }

                append = !!append;
                extras = extras || {};
                var nextPage = append ? Number(this.meta.current_page || 1) + 1 : 1;
                if (append && !this.meta.has_more) {
                    return;
                }

                var seq = ++this.libraryFetchSeq;
                var silent = !!extras.silent;
                if (!silent && !append) {
                    this[loadingKey] = true;
                }
                if (append) {
                    this.loadingMore = true;
                }

                try {
                    var res = await fetch(this.buildLibraryQueryUrl(nextPage, extras), {
                        credentials: 'same-origin',
                        headers: jsonFetchHeaders(),
                    });
                    if (seq !== this.libraryFetchSeq) {
                        return;
                    }
                    if (!res.ok) {
                        return;
                    }
                    var result = await res.json();
                    if (seq !== this.libraryFetchSeq) {
                        return;
                    }
                    this.applyLibraryFetchResult(result, append);
                } finally {
                    if (seq === this.libraryFetchSeq && !silent && !append) {
                        this[loadingKey] = false;
                    }
                    if (seq === this.libraryFetchSeq) {
                        this.loadingMore = false;
                    }
                }
            },

            loadMoreLibraryCards() {
                if (this[loadingKey] || this.loadingMore || !this.meta.has_more) {
                    return;
                }
                this.refetchLibrary(true, {});
            },
        };
    }

    window.TheraLinkExerciseLibrary = {
        formatBodyAreaLabel: formatBodyAreaLabel,
        formatTargetMuscleLabel: formatTargetMuscleLabel,
        formatDifficultyLabel: formatDifficultyLabel,
        formatCount: formatCount,
        jsonFetchHeaders: jsonFetchHeaders,
        createExerciseLibraryList: createExerciseLibraryList,
    };

    window.createExerciseLibraryList = createExerciseLibraryList;
})(window);
