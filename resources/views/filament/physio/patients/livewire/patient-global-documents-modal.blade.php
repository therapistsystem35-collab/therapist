@php
    $groups = $this->documentGroups;
    $fileTotal = 0;
    foreach ($groups as $group) {
        $fileTotal += count($group['files']);
    }
    $groupKeys = array_column($groups, 'key');
@endphp

<div
    class="pp-gfiles-host"
    x-data="{
        open: false,
        deleteOpen: false,
        deleteSubmitting: false,
        pendingKind: '',
        pendingId: 0,
        pendingName: '',
        query: '',
        type: 'all',
        closed: {},
        selected: null,
        transferring: false,
        saving: false,
        progress: 0,
        downloadingKey: '',
        statusText: 'Pick a group, then add files.',
        closeGlobalFiles() {
            if (this.transferring || this.saving) return;
            this.open = false;
        },
        fileVisible(name, groupTitle, type, category) {
            if (this.type !== 'all' && type !== this.type) return false;
            const q = this.query.trim().toLowerCase();
            if (q === '') return true;
            return (name + ' ' + groupTitle + ' ' + (category || '')).toLowerCase().includes(q);
        },
        groupVisible(title, files) {
            if (this.query.trim() === '' && this.type === 'all') return true;
            return files.some((file) => this.fileVisible(file.name, title, file.type, file.category || ''));
        },
        matchCount(title, files) {
            return files.filter((file) => this.fileVisible(file.name, title, file.type, file.category || '')).length;
        },
        totalShown(groups) {
            return groups.reduce((sum, group) => sum + this.matchCount(group.title, group.files), 0);
        },
        isClosed(key) {
            return this.query.trim() === '' && !!this.closed[key];
        },
        toggle(key) {
            this.closed[key] = !this.closed[key];
        },
        expandAll() { this.closed = {}; },
        collapseAll(keys) {
            const next = {};
            keys.forEach((key) => { next[key] = true; });
            this.closed = next;
        },
        selectFile(file) { this.selected = file; },
        isSelected(file) {
            return !!this.selected && this.selected.id === file.id && this.selected.kind === file.kind;
        },
        askDelete(file) {
            this.pendingKind = file.kind;
            this.pendingId = file.id;
            this.pendingName = file.name;
            this.deleteOpen = true;
        },
        downloadKey(file) {
            return file ? file.kind + ':' + file.id : '';
        },
        isDownloading(file) {
            return !!file && this.downloadingKey !== '' && this.downloadingKey === this.downloadKey(file);
        },
        async startDownload(file) {
            if (!file || this.downloadingKey) return;
            this.downloadingKey = this.downloadKey(file);
            this.statusText = 'Preparing ' + file.name + '…';
            try {
                const url = await this.$wire.downloadGlobalDocument(file.kind, file.id);
                if (!url) {
                    this.statusText = 'Download failed.';
                    return;
                }
                const frame = document.createElement('iframe');
                frame.hidden = true;
                frame.title = 'Download';
                frame.src = url;
                document.body.appendChild(frame);
                setTimeout(() => frame.remove(), 60000);
                this.statusText = 'Download started for ' + file.name + '.';
            } catch (e) {
                this.statusText = 'Download failed.';
            } finally {
                this.downloadingKey = '';
            }
        },
        chooseFiles() {
            if (!this.$wire.uploadGroup) {
                this.statusText = 'Pick a group, then add files.';
                return;
            }
            this.$refs.files.click();
        },
        onSettled(event) {
            this.saving = false;
            this.transferring = false;
            this.progress = 0;
            const detail = event.detail || {};
            if (detail.message) this.statusText = detail.message;
            const groups = detail.groups || [];
            if (this.selected && !groups.some((group) => (group.files || []).some((file) => file.id === this.selected.id && file.kind === this.selected.kind))) {
                this.selected = null;
            }
        },
    }"
    x-on:open-global-documents.window="if (window.innerWidth >= 768) { open = true; $wire.$refresh() }"
    x-on:resize.window="if (window.innerWidth < 768) open = false"
    x-on:global-documents-settled.window="onSettled($event)"
    x-on:livewire-upload-start="if ($event.target === $refs.files) { transferring = true; saving = false; progress = 0; statusText = 'Uploading…'; }"
    x-on:livewire-upload-progress="if ($event.target === $refs.files) { progress = $event.detail.progress || 0; }"
    x-on:livewire-upload-finish="if ($event.target === $refs.files) { transferring = false; progress = 100; saving = true; statusText = 'Saving…'; }"
    x-on:livewire-upload-error="if ($event.target === $refs.files) { transferring = false; saving = false; progress = 0; statusText = 'Upload failed. Try again.'; }"
>
    <x-form-modal
        :title="$this->patientName.' · All files'"
        :subtitle="$fileTotal.' '.($fileTotal === 1 ? 'file' : 'files').' · '.count($groups).' '.(\Illuminate\Support\Str::plural('group', count($groups)))"
        alpine-show="open"
        alpine-close-method="closeGlobalFiles()"
        lock-when="transferring || saving"
        dialog-id="global-patient-files"
        modal-class="tm-modal--global-docs"
    >
        <div class="pp-gfiles">
            <div class="pp-gfiles__bar">
                <input
                    class="pp-gfiles__search"
                    type="search"
                    placeholder="Search by title, file or page…"
                    aria-label="Search files"
                    x-model="query"
                >
                <button type="button" class="pp-gfiles__chip" x-bind:aria-pressed="type === 'all' ? 'true' : 'false'" x-on:click="type = 'all'">All</button>
                <button type="button" class="pp-gfiles__chip" x-bind:aria-pressed="type === 'pdf' ? 'true' : 'false'" x-on:click="type = 'pdf'">PDF</button>
                <button type="button" class="pp-gfiles__chip" x-bind:aria-pressed="type === 'img' ? 'true' : 'false'" x-on:click="type = 'img'">Images</button>
                <button type="button" class="pp-gfiles__chip" x-bind:aria-pressed="type === 'vid' ? 'true' : 'false'" x-on:click="type = 'vid'">Video</button>
                <button type="button" class="pp-gfiles__chip" x-bind:aria-pressed="type === 'doc' ? 'true' : 'false'" x-on:click="type = 'doc'">Docs</button>
            </div>

            <div class="pp-gfiles__body">
                <div class="pp-gfiles__tree-wrap">
                    <div class="pp-gfiles__tools">
                        <span x-text="totalShown(@js($groups)) + ' of ' + @js($fileTotal) + ' files'"></span>
                        <span>
                            <button type="button" class="pp-gfiles__link" x-on:click="expandAll()">Expand all</button>
                            <span aria-hidden="true"> · </span>
                            <button type="button" class="pp-gfiles__link" x-on:click="collapseAll(@js($groupKeys))">Collapse all</button>
                        </span>
                    </div>

                    <ul class="pp-gfiles__tree">
                        <li class="pp-gfiles__node pp-gfiles__node--root is-open">
                            <div class="pp-gfiles__row pp-gfiles__row--root">
                                <x-physio.icon name="folder" class="pp-gfiles__folder" aria-hidden="true" />
                                <span>Patient files</span>
                                <span class="pp-gfiles__badge" x-text="totalShown(@js($groups))"></span>
                            </div>
                            <ul>
                                @foreach ($groups as $group)
                                    <li
                                        class="pp-gfiles__node"
                                        wire:key="global-group-{{ $group['key'] }}"
                                        x-show="groupVisible(@js($group['title']), @js($group['files']))"
                                        x-bind:class="isClosed(@js($group['key'])) ? 'is-closed' : 'is-open'"
                                    >
                                        <button
                                            type="button"
                                            class="pp-gfiles__row"
                                            x-on:click="toggle(@js($group['key']))"
                                            x-bind:aria-expanded="isClosed(@js($group['key'])) ? 'false' : 'true'"
                                        >
                                            <x-physio.icon name="chevron-right" class="pp-gfiles__chev" aria-hidden="true" />
                                            <x-physio.icon name="folder" class="pp-gfiles__folder" aria-hidden="true" />
                                            <span class="pp-gfiles__label">{{ $group['title'] }}</span>
                                            @unless ($group['open'])
                                                <span class="pp-gfiles__closed">Closed</span>
                                            @endunless
                                            <span class="pp-gfiles__badge" x-text="matchCount(@js($group['title']), @js($group['files']))"></span>
                                        </button>
                                        <ul>
                                            @forelse ($group['files'] as $file)
                                                <li
                                                    class="pp-gfiles__file"
                                                    wire:key="global-file-{{ $file['kind'] }}-{{ $file['id'] }}"
                                                    x-show="fileVisible(@js($file['name']), @js($group['title']), @js($file['type']), @js($file['category'] ?? ''))"
                                                >
                                                    <button
                                                        type="button"
                                                        class="pp-gfiles__row pp-gfiles__row--file"
                                                        x-on:click="selectFile(@js($file + ['group' => $group['title']]))"
                                                        x-bind:aria-selected="isSelected(@js($file)) ? 'true' : 'false'"
                                                    >
                                                        <span class="pp-gfiles__type pp-gfiles__type--{{ $file['type'] }}">{{ $file['type_label'] }}</span>
                                                        <span class="pp-gfiles__name">{{ $file['name'] }}</span>
                                                        <span class="pp-gfiles__date">{{ $file['short_date'] }}</span>
                                                    </button>
                                                    <div class="pp-gfiles__file-actions">
                                                        <button
                                                            type="button"
                                                            class="pp-gfiles__icon-btn"
                                                            x-on:click="startDownload(@js($file))"
                                                            x-bind:disabled="isDownloading(@js($file))"
                                                            x-bind:aria-busy="isDownloading(@js($file)) ? 'true' : 'false'"
                                                            aria-label="Download {{ $file['name'] }}"
                                                            title="Download"
                                                        >
                                                            <span class="tl-loading-spinner tl-loading-spinner--btn" x-show="isDownloading(@js($file))" x-cloak aria-hidden="true"></span>
                                                            <span x-show="!isDownloading(@js($file))">
                                                                <x-physio.icon name="download" class="pp-gfiles__icon" aria-hidden="true" />
                                                            </span>
                                                        </button>
                                                        @if ($file['can_delete'])
                                                            <button
                                                                type="button"
                                                                class="pp-gfiles__icon-btn pp-gfiles__icon-btn--danger"
                                                                x-on:click="askDelete(@js($file))"
                                                                aria-label="Delete {{ $file['name'] }}"
                                                                title="Delete"
                                                            >
                                                                <x-physio.icon name="trash" class="pp-gfiles__icon" aria-hidden="true" />
                                                            </button>
                                                        @endif
                                                    </div>
                                                </li>
                                            @empty
                                                <li class="pp-gfiles__none">No files yet</li>
                                            @endforelse
                                        </ul>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    </ul>
                    <p
                        class="pp-gfiles__none"
                        x-show="(query.trim() !== '' || type !== 'all') && totalShown(@js($groups)) === 0"
                        x-cloak
                    >No files match. Try another word or switch the type filter.</p>
                </div>

                <div class="pp-gfiles__preview">
                    <div class="pp-gfiles__preview-empty" x-show="!selected">
                        <strong>Select a file</strong>
                        <span>Its details and where it was saved will show here.</span>
                    </div>
                    <div x-show="selected" x-cloak>
                        <div class="pp-gfiles__preview-mark">
                            <span class="pp-gfiles__type pp-gfiles__type--lg" x-bind:class="'pp-gfiles__type--' + (selected ? selected.type : 'doc')" x-text="selected ? selected.type_label : ''"></span>
                        </div>
                        <h3 class="pp-gfiles__preview-title" x-text="selected ? selected.name : ''"></h3>
                        <div class="pp-gfiles__trail">
                            <span>Patient files</span>
                            <span aria-hidden="true">›</span>
                            <span x-text="selected ? selected.group : ''"></span>
                        </div>
                        <dl class="pp-gfiles__meta">
                            <dt>Type</dt>
                            <dd x-text="selected ? selected.type_label : ''"></dd>
                            <dt>Size</dt>
                            <dd x-text="selected ? selected.size : ''"></dd>
                            <dt>Uploaded</dt>
                            <dd x-text="selected ? selected.date : ''"></dd>
                            <dt x-show="selected && selected.category">Category</dt>
                            <dd x-show="selected && selected.category" x-text="selected ? (selected.category || '') : ''"></dd>
                        </dl>
                        <div class="pp-gfiles__preview-actions">
                            <button
                                type="button"
                                class="tm-btn tm-btn--primary"
                                x-on:click="selected && startDownload(selected)"
                                x-bind:disabled="selected && isDownloading(selected)"
                                x-bind:aria-busy="selected && isDownloading(selected) ? 'true' : 'false'"
                            >
                                <span class="tl-loading-spinner tl-loading-spinner--btn" x-show="selected && isDownloading(selected)" x-cloak aria-hidden="true"></span>
                                <span x-text="selected && isDownloading(selected) ? 'Preparing…' : 'Download'">Download</span>
                            </button>
                            <button type="button" class="tm-btn tm-btn--danger" x-show="selected && selected.can_delete" x-cloak x-on:click="selected && askDelete(selected)">Delete</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pp-gfiles__foot">
                @error('uploadGroup')
                    <p class="tm-error tm-error--banner" role="alert">{{ $message }}</p>
                @enderror
                @error('globalUploadFiles')
                    <p class="tm-error tm-error--banner" role="alert">{{ $message }}</p>
                @enderror
                @error('globalUploadFiles.*')
                    <p class="tm-error tm-error--banner" role="alert">{{ $message }}</p>
                @enderror

                <div class="pp-gfiles__foot-row">
                    <label class="pp-gfiles__upload-label" for="global-files-group">Upload to</label>
                    <select id="global-files-group" class="pp-gfiles__select" wire:model.live="uploadGroup" aria-label="Group" x-bind:disabled="transferring || saving">
                        @foreach ($groups as $group)
                            @if ($group['open'])
                                <option value="{{ $group['key'] }}">{{ $group['title'] }} ({{ count($group['files']) }})</option>
                            @endif
                        @endforeach
                    </select>
                    <input
                        x-ref="files"
                        class="pp-gfiles__file-input"
                        type="file"
                        multiple
                        wire:model="globalUploadFiles"
                        accept=".pdf,.jpg,.jpeg,.png,.webp"
                        aria-label="Files to upload"
                    >
                    <button
                        type="button"
                        class="tm-btn tm-btn--primary"
                        x-on:click="chooseFiles()"
                        x-bind:disabled="transferring || saving"
                    >
                        <span class="tl-loading-spinner tl-loading-spinner--btn" x-show="transferring || saving" x-cloak aria-hidden="true"></span>
                        <span x-text="saving ? 'Saving…' : (transferring ? 'Uploading…' : 'Choose files and upload')">Choose files and upload</span>
                    </button>
                    <span class="pp-gfiles__status" role="status" x-text="statusText">Pick a group, then add files.</span>
                </div>
                <div class="tl-loading-upload__track pp-gfiles__track" x-show="transferring || saving" x-cloak>
                    <div class="tl-loading-upload__fill" x-bind:style="'width:' + progress + '%'"></div>
                </div>
            </div>
        </div>
    </x-form-modal>

    <x-confirm-modal
        title="Delete this file?"
        subtitle="This removes the file from the group it was saved in."
        alpine-show="deleteOpen"
        lock-when="deleteSubmitting"
        dialog-id="global-files-delete"
    >
        <p class="tm-confirm-text">Delete <strong x-text="pendingName"></strong>?</p>
        <x-slot:footer>
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="deleteSubmitting" x-on:click="deleteOpen = false">Cancel</button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="deleteSubmitting"
                x-on:click="
                    if (deleteSubmitting) return;
                    deleteSubmitting = true;
                    $wire.deleteGlobalDocument(pendingKind, pendingId)
                        .catch(() => {})
                        .finally(() => { deleteSubmitting = false; deleteOpen = false; });
                "
            >
                <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
            </button>
        </x-slot:footer>
    </x-confirm-modal>
</div>
