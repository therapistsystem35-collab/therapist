window.physioProfilePage = function (el) {
    var folderBaseUrl = el.dataset.folderBaseUrl || '';
    var patientId = Number(el.dataset.patientId || 0);
    var folders = [];

    try {
        folders = JSON.parse(el.dataset.folders || '[]');
    } catch (error) {
        folders = [];
    }

    return {
        folderBaseUrl: folderBaseUrl,
        patientId: patientId,
        folders: folders,
        showCreateFolderModal: false,
        folderName: '',
        folderType: 'notes',
        folderError: '',
        openCreateFolderModal() {
            this.folderError = '';
            this.folderName = '';
            this.folderType = 'notes';
            this.showCreateFolderModal = true;
        },
        closeCreateFolderModal() {
            this.folderError = '';
            this.folderName = '';
            this.folderType = 'notes';
            this.showCreateFolderModal = false;
        },
        createFolder() {
            var name = this.folderName.trim();

            if (!name) {
                this.folderError = 'Folder name is required.';
                return;
            }

            var nextId = this.folders.length
                ? Math.max.apply(null, this.folders.map(function (folder) {
                    return Number(folder.id) || 0;
                })) + 1
                : 1;

            this.folders.unshift({
                id: nextId,
                name: name,
                type: this.folderType,
            });

            this.closeCreateFolderModal();
        },
        folderDescription(type) {
            return type === 'files'
                ? 'Scans, reports and uploaded documents.'
                : 'Session notes and therapist remarks.';
        },
        folderCountLabel(folder) {
            var seed = Number(folder.id) || 1;

            return folder.type === 'files'
                ? (seed + 2) + ' files'
                : (seed + 4) + ' notes';
        },
        folderTitle(folder) {
            return folder.name;
        },
        folderUrl(folder) {
            var params = new URLSearchParams({
                patient_id: this.patientId,
                folder_id: folder.id,
                folder_name: folder.name,
                folder_type: folder.type,
            });

            return this.folderBaseUrl + '?' + params.toString();
        },
    };
};
