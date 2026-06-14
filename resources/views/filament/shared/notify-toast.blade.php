<template x-teleport="body">
    <div
        x-data="{
            toasts: [],
            add(event) {
                const id = Date.now();
                this.toasts.push({
                    id,
                    type:    event.detail.type    ?? 'success',
                    message: event.detail.message ?? ''
                });
                setTimeout(() => this.remove(id), 4000);
            },
            remove(id) {
                this.toasts = this.toasts.filter(t => t.id !== id);
            }
        }"
        x-on:notify.window="add($event)"
        style="position:fixed; top:20px; right:20px; z-index:99999;
               display:flex; flex-direction:column; gap:10px;
               pointer-events:none;">

        <template x-for="toast in toasts" :key="toast.id">
            <div
                x-show="true"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 transform translate-x-8"
                x-transition:enter-end="opacity-100 transform translate-x-0"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                :style="`
                    background: ${ toast.type === 'error'   ? '#dc2626' :
                                   toast.type === 'warning' ? '#d97706' :
                                   '#16a34a' };
                    color: #ffffff;
                    padding: 12px 18px;
                    border-radius: 10px;
                    font-size: 14px;
                    font-weight: 500;
                    max-width: 360px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                    pointer-events: auto;
                    cursor: pointer;
                `"
                x-on:click="remove(toast.id)">
                <span x-text="toast.message"></span>
            </div>
        </template>
    </div>
</template>
