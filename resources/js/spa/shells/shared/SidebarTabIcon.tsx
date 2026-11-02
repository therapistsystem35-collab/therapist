/** Sidebar open/close glyph — panel with a left rail (not a burger). */
export function SidebarTabIcon({ className = 'size-4' }: { className?: string }) {
  return (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
      <rect x="3.75" y="4.75" width="16.5" height="14.5" rx="2" />
      <path d="M9 5v14" />
    </svg>
  );
}
