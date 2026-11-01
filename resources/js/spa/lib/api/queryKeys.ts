/** TanStack Query keys, one namespace per panel. Add keys as endpoints are built. */
export const queryKeys = {
  me: ['me'] as const,
  /** Shell data per panel (sidebar, header, search) — lib/shell/useShell. */
  shell: (panel: string) => ['shell', panel] as const,
  /** Sidebar Notifications badge, any panel. */
  unreadCount: (panel: string) => ['notifications', 'unread-count', panel] as const,
  notifications: (filters: { tab: string; range: string; from: string; to: string; search: string; page: number }) =>
    ['notifications', 'inbox', filters] as const,
  admin: {
    contactSubmissionsUnviewed: ['admin', 'contact-submissions', 'unviewed-count'] as const,
    dashboard: ['admin', 'dashboard'] as const,
    onlineAccounts: (adminIds: number[], therapistIds: number[]) =>
      ['admin', 'dashboard', 'online-accounts', adminIds, therapistIds] as const,
    admins: (page: number) => ['admin', 'admins', page] as const,
  },
  physio: {
    briefUsage: ['physio', 'brief-usage'] as const,
    popups: ['physio', 'popups'] as const,
  },
  patient: {
    profile: (patientId: string | null) => ['patient', 'profile', patientId] as const,
    home: ['patient', 'home'] as const,
    therapist: (patientId: string) => ['patient', 'therapist', patientId] as const,
    case: (injuryId: string) => ['patient', 'case', injuryId] as const,
    caseExercises: (injuryId: string, sessionId: string) => ['patient', 'case', injuryId, 'exercises', sessionId] as const,
    bookingOptions: ['patient', 'booking', 'options'] as const,
    bookingDays: (therapistId: string, locationId: string) => ['patient', 'booking', 'days', therapistId, locationId] as const,
    bookingSlots: (therapistId: string, locationId: string, date: string) =>
      ['patient', 'booking', 'slots', therapistId, locationId, date] as const,
    bookingMine: ['patient', 'booking', 'mine'] as const,
  },
};
