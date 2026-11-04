{{-- Rendered by AdminPanelProvider (CONTENT_START) only while maintenance mode is on. --}}
<style nonce="{{ $cspNonce ?? '' }}">
    .admin-maintenance-banner { --amb-bg:#fff7e6;--amb-border:#f1cf8a;--amb-text:#7a4f00;--amb-accent:#d99a22;display:flex;align-items:center;gap:.6rem;margin:0 0 1rem;padding:.65rem .9rem;border:1px solid var(--amb-border);border-left:4px solid var(--amb-accent);border-radius:.6rem;background:var(--amb-bg);color:var(--amb-text);font-size:.875rem;font-weight:600;line-height:1.35 }
    .dark .admin-maintenance-banner { --amb-bg:#3a2a0a;--amb-border:#8a6a22;--amb-text:#f6d48f;--amb-accent:#f0b43a }
    .admin-maintenance-banner__icon { flex:none;width:1.15rem;height:1.15rem;color:var(--amb-accent) }
    .admin-maintenance-banner__link { margin-inline-start:auto;color:inherit;font-weight:700;text-decoration:underline;white-space:nowrap }
    @media (max-width: 640px) {
        .admin-maintenance-banner { flex-wrap:wrap;font-size:.8125rem }
        .admin-maintenance-banner__link { margin-inline-start:1.75rem }
    }
</style>
<div class="admin-maintenance-banner" role="status">
    <svg class="admin-maintenance-banner__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m0 3.75h.008M10.29 3.86 1.82 18a1.875 1.875 0 0 0 1.61 2.82h17.14a1.875 1.875 0 0 0 1.61-2.82L13.71 3.86a1.875 1.875 0 0 0-3.42 0Z" />
    </svg>
    <span>Maintenance mode is on. Only admins can use TheraLink.</span>
    <a class="admin-maintenance-banner__link" href="{{ $settingsUrl }}" wire:navigate>Settings</a>
</div>
