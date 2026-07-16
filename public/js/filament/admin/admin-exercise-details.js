window.adminExerciseDetailsPage = function (payload) {
    payload = payload || {};

    function resolveWire(component) {
        if (component.$wire) {
            return component.$wire;
        }
        var root = component.$root;
        if (!root || !window.Livewire || typeof window.Livewire.find !== 'function') {
            return null;
        }
        var host = root.closest('[wire\\:id]');
        if (!host) {
            return null;
        }
        var id = host.getAttribute('wire:id');
        if (!id) {
            return null;
        }
        return window.Livewire.find(id);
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

        return text
            .split('_')
            .map(function (part) {
                return part.charAt(0).toUpperCase() + part.slice(1);
            })
            .join(' ');
    }

    function formatTargetMuscleLabel(value) {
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

    function formatDifficultyLabel(value) {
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

    function formatWireError(error) {
        if (!error) {
            return 'Request failed.';
        }
        if (typeof error === 'string') {
            return error;
        }
        if (error.message) {
            return error.message;
        }
        return 'Request failed.';
    }

    function clonePlainPayload(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    function emptySessionUsageFilters() {
        return {
            search: '',
            therapist_id: '',
        };
    }

    function emptySessionUsageStats() {
        return {
            total: 0,
            unique_patients: 0,
            unique_sessions: 0,
            earliest_date_label: null,
            latest_date_label: null,
        };
    }

    function emptySessionUsagePagination() {
        return {
            current_page: 1,
            last_page: 1,
            per_page: 50,
            total: 0,
            from: 0,
            to: 0,
            has_more_pages: false,
            capped: false,
            full_total: 0,
        };
    }

    return {
        editModalOpen: false,
        deleteModalOpen: false,
        exerciseEditSubmitting: false,
        deleteConfirming: false,
        exerciseId: payload.exerciseId !== null && payload.exerciseId !== undefined ? Number(payload.exerciseId) : 0,
        exercise: payload.exercise || {},
        sessionUsageJsonUrl: payload.sessionUsageJsonUrl || '',
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        formatBodyAreaLabel: formatBodyAreaLabel,
        formatTargetMuscleLabel: formatTargetMuscleLabel,
        formatDifficultyLabel: formatDifficultyLabel,
        difficulties: (payload.filterOptions && payload.filterOptions.difficulties) || [],
        targetMuscles: (payload.filterOptions && payload.filterOptions.target_muscles) || [],
        exercisesIndexUrl: typeof payload.exercisesIndexUrl === 'string' ? payload.exercisesIndexUrl : '',
        sessionUsage: {
            loading: false,
            loaded: false,
            rows: [],
            stats: emptySessionUsageStats(),
            pagination: emptySessionUsagePagination(),
            therapistOptions: [],
            filters: emptySessionUsageFilters(),
        },
        sessionUsageWatchReady: false,
        sessionUsageFetchSeq: 0,
        init() {
            var self = this;
            var filterKeys = [
                'search',
                'therapist_id',
            ];
            filterKeys.forEach(function (key) {
                self.$watch('sessionUsage.filters.' + key, function (next, prev) {
                    if (!self.sessionUsageWatchReady || next === prev) {
                        return;
                    }
                    self.loadSessionUsagePage(1);
                });
            });
            this.loadSessionUsagePage(1).finally(function () {
                self.sessionUsageWatchReady = true;
            });
        },
        formatCount(n) {
            var value = Number(n) || 0;
            try {
                return new Intl.NumberFormat().format(value);
            } catch (e) {
                return String(value);
            }
        },
        sessionUsageFiltersPayload() {
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return {
                search: String(filters.search || '').trim(),
                therapist_id: String(filters.therapist_id || '').trim(),
            };
        },
        sessionUsageHasActiveFilters() {
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return (
                String(filters.search || '').trim() !== '' ||
                String(filters.therapist_id || '').trim() !== ''
            );
        },
        resetSessionUsageFilters() {
            this.clearSessionUsageFilters();
        },
        sessionUsageDateRangeLabel() {
            var stats = this.sessionUsage.stats || emptySessionUsageStats();
            if (stats.earliest_date_label && stats.latest_date_label) {
                return stats.earliest_date_label + ' – ' + stats.latest_date_label;
            }
            if (stats.earliest_date_label) {
                return 'From ' + stats.earliest_date_label;
            }
            if (stats.latest_date_label) {
                return 'Through ' + stats.latest_date_label;
            }

            return '—';
        },
        clearSessionUsageFilters() {
            this.sessionUsage.filters = emptySessionUsageFilters();
            if (this.sessionUsageWatchReady) {
                this.loadSessionUsagePage(1);
            }
        },
        applySessionUsageResult(result) {
            if (!result) {
                return;
            }
            this.sessionUsage.rows = Array.isArray(result.rows) ? result.rows : [];
            if (result.stats && typeof result.stats === 'object') {
                this.sessionUsage.stats = {
                    total: Number(result.stats.total) || 0,
                    unique_patients: Number(result.stats.unique_patients) || 0,
                    unique_sessions: Number(result.stats.unique_sessions) || 0,
                    earliest_date_label: result.stats.earliest_date_label || null,
                    latest_date_label: result.stats.latest_date_label || null,
                };
            }
            if (result.pagination && typeof result.pagination === 'object') {
                this.sessionUsage.pagination = {
                    current_page: Number(result.pagination.current_page) || 1,
                    last_page: Number(result.pagination.last_page) || 1,
                    per_page: Number(result.pagination.per_page) || 50,
                    total: Number(result.pagination.total) || 0,
                    from: Number(result.pagination.from) || 0,
                    to: Number(result.pagination.to) || 0,
                    has_more_pages: !!result.pagination.has_more_pages,
                    capped: !!result.pagination.capped,
                    full_total: Number(result.pagination.full_total) || 0,
                };
            }
            if (Array.isArray(result.therapist_filter_options)) {
                this.sessionUsage.therapistOptions = result.therapist_filter_options;
            }
        },
        sessionUsageVisiblePages() {
            var pagination = this.sessionUsage.pagination || emptySessionUsagePagination();
            var current = Number(pagination.current_page) || 1;
            var last = Number(pagination.last_page) || 1;
            var pages = [];
            var start = Math.max(1, current - 2);
            var end = Math.min(last, current + 2);
            for (var p = start; p <= end; p += 1) {
                pages.push(p);
            }

            return pages;
        },
        goToSessionUsagePage(target) {
            var pagination = this.sessionUsage.pagination || emptySessionUsagePagination();
            if (target < 1 || target > pagination.last_page || target === pagination.current_page) {
                return;
            }
            this.loadSessionUsagePage(target);
        },
        async loadSessionUsagePage(page) {
            if (!this.sessionUsageJsonUrl) {
                return;
            }
            var seq = ++this.sessionUsageFetchSeq;
            this.sessionUsage.loading = true;
            try {
                var url = new URL(this.sessionUsageJsonUrl, window.location.origin);
                url.searchParams.set('page', String(page));
                var filters = this.sessionUsageFiltersPayload();
                Object.keys(filters).forEach(function (key) {
                    var value = filters[key];
                    if (value === null || value === undefined || value === '') {
                        return;
                    }
                    url.searchParams.set(key, String(value));
                });
                var csrf = document.querySelector('meta[name="csrf-token"]');
                var headers = {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                if (csrf && csrf.getAttribute('content')) {
                    headers['X-CSRF-TOKEN'] = csrf.getAttribute('content');
                }
                var res = await fetch(url.toString(), {
                    credentials: 'same-origin',
                    headers: headers,
                });
                if (seq !== this.sessionUsageFetchSeq) {
                    return;
                }
                if (!res.ok) {
                    return;
                }
                var result = await res.json();
                if (seq !== this.sessionUsageFetchSeq) {
                    return;
                }
                if (result && result.ok) {
                    this.applySessionUsageResult(result);
                }
            } catch (e) {
                if (seq === this.sessionUsageFetchSeq) {
                    console.error(formatWireError(e));
                }
            } finally {
                if (seq === this.sessionUsageFetchSeq) {
                    this.sessionUsage.loading = false;
                    this.sessionUsage.loaded = true;
                }
            }
        },
        valueOrDash(v) {
            if (v === null || v === undefined) {
                return '—';
            }
            var s = String(v).trim();

            return s === '' ? '—' : s;
        },
        formatImagesCount() {
            var n = Number((this.exercise && this.exercise.images_count) || 0);
            try {
                return new Intl.NumberFormat().format(n);
            } catch (e) {
                return String(n);
            }
        },
        formatTimestamp(iso) {
            if (!iso) {
                return '—';
            }
            try {
                var d = new Date(String(iso));
                if (isNaN(d.getTime())) {
                    return '—';
                }
                var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                var hh = String(d.getHours()).padStart(2, '0');
                var mm = String(d.getMinutes()).padStart(2, '0');

                return months[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear() + ' · ' + hh + ':' + mm;
            } catch (e) {
                return '—';
            }
        },
        get statusLabel() {
            return this.exercise && this.exercise.is_active
                ? 'Active — available for assignment'
                : 'Inactive — hidden from active use';
        },
        get libraryTypeLabel() {
            return this.exercise && this.exercise.is_default
                ? 'Default (built-in stock entry)'
                : 'Custom entry';
        },
        closeEditModal() {
            if (this.exerciseEditSubmitting) {
                return;
            }
            this.editModalOpen = false;
            this.$wire.resetEditForm();
        },
    };
};
