{{-- Shared Alpine provider state for LaralCN sidebar shells (Admin + Physio). --}}
@props([
    'cookieName' => 'sidebar_state',
    'sidebarOpen' => true,
    'tabletCollapseDefault' => false,
])
open: @js((bool) $sidebarOpen),
openMobile: false,
isMobile: false,
_lockScrollY: 0,
storageKey: @js($cookieName . '_desktop_open'),
get state() { return this.open ? 'expanded' : 'collapsed' },
toggleSidebar() {
    if (this.isMobile) { this.openMobile = !this.openMobile; }
    else { this.open = !this.open; }
},
lockBodyScroll() {
    this._lockScrollY = window.scrollY || window.pageYOffset || 0;
    document.documentElement.classList.add('laralcn-sidebar-mobile-open');
    document.body.classList.add('laralcn-sidebar-mobile-open');
    document.body.style.top = `-${this._lockScrollY}px`;
},
unlockBodyScroll() {
    document.documentElement.classList.remove('laralcn-sidebar-mobile-open');
    document.body.classList.remove('laralcn-sidebar-mobile-open');
    document.body.style.top = '';
    window.scrollTo(0, this._lockScrollY || 0);
},
init() {
    const mq = window.matchMedia('(max-width: 767px)');
    const tabletMq = window.matchMedia('(min-width: 768px) and (max-width: 1023px)');
    const tabletCollapseDefault = @js((bool) $tabletCollapseDefault);
    try {
        const stored = window.localStorage.getItem(this.storageKey);
        if (stored === 'true' || stored === 'false') {
            this.open = stored === 'true';
        } else if (tabletCollapseDefault && tabletMq.matches) {
            this.open = false;
        }
    } catch (e) {}
    this.isMobile = mq.matches;
    mq.addEventListener('change', (e) => {
        this.isMobile = e.matches;
        if (! e.matches && this.openMobile) {
            this.openMobile = false;
        }
    });
    this.$watch('open', (v) => {
        document.cookie = `{{ $cookieName }}=${v}; path=/; max-age=604800`;
        try {
            window.localStorage.setItem(this.storageKey, v ? 'true' : 'false');
        } catch (e) {}
    });
    this.$watch('openMobile', (v) => {
        if (v) { this.lockBodyScroll(); }
        else { this.unlockBodyScroll(); }
    });
    window.addEventListener('keydown', (e) => {
        if (e.key === 'b' && (e.metaKey || e.ctrlKey)) {
            e.preventDefault();
            this.toggleSidebar();
        }
    });
},
