<script nonce="{{ $cspNonce }}" data-navigate-once>
    document.addEventListener('livewire:navigated', () => {
        const icon = document.querySelector('link[rel="icon"]');

        if (icon) {
            icon.href = icon.href.split('?')[0] + '?v=' + Date.now();
        }
    });
</script>
