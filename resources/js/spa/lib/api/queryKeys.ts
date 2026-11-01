/** TanStack Query keys, one namespace per panel. Add keys as endpoints are built. */
export const queryKeys = {
  me: ['me'] as const,
  /** Shell data per panel (sidebar, header, search) — lib/shell/useShell. */
  shell: (panel: string) => ['shell', panel] as const,
  /** Sidebar Notifications badge, any panel. */
  unreadCount: (panel: string) => ['notifications', 'unread-count', panel] as const,
  admin: {
    contactSubmissionsUnviewed: ['admin', 'contact-submissions', 'unviewed-count'] as const,
  },
  physio: {
    briefUsage: ['physio', 'brief-usage'] as const,
    popups: ['physio', 'popups'] as const,
  },
  patient: {},
};
