<div
    id="tl-nav-progress"
    class="tl-loading-nav"
    aria-hidden="true"
    role="progressbar"
>
    <div class="tl-loading-nav__track">
        <div class="tl-loading-nav__bar"></div>
    </div>
</div>

<script>
    (() => {
        const bar = document.getElementById('tl-nav-progress');
        if (!bar || bar.dataset.tlNavBound === '1') {
            return;
        }

        bar.dataset.tlNavBound = '1';

        const show = () => bar.classList.add('is-active');
        const hide = () => bar.classList.remove('is-active');

        document.addEventListener('livewire:navigate', show);
        document.addEventListener('livewire:navigated', hide);
        document.addEventListener('livewire:navigate-error', hide);
    })();
</script>
