/**
 * Batch J1 — empty outlet OK. J2+ ports Blade markup 1:1 into this tree.
 * Do not restyle onto panel theme tokens.
 */
export function PublicPreviewApp() {
    const boot = window.__PUBLIC_REACT__;

    if (!boot) {
        return (
            <main id="main-content" className="tl-main" tabIndex={-1}>
                <p>Public React preview boot payload missing.</p>
            </main>
        );
    }

    return (
        <main id="main-content" className="tl-main" tabIndex={-1}>
            <p>
                Public React preview — <strong>{boot.page}</strong> ({boot.locale}
                {boot.direction === 'rtl' ? ', rtl' : ''}). Markup port starts at J2; CSS is the
                freeze sheets from Blade.
            </p>
        </main>
    );
}
