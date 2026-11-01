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
    broadcastPlans: ['admin', 'broadcast', 'plans'] as const,
    broadcastUsers: (term: string, exclude: string[]) => ['admin', 'broadcast', 'users', term, exclude] as const,
    broadcastPreview: (audience: string, planId: string, userIds: string[]) =>
      ['admin', 'broadcast', 'preview', audience, planId, userIds] as const,
    therapists: (filters: { search: string; status: string; planId: string; ending: string; page: number }) =>
      ['admin', 'therapists', filters] as const,
    therapistOptions: ['admin', 'therapists', 'options'] as const,
    therapist: (id: string) => ['admin', 'therapist', id] as const,
    therapistSubscriptions: (id: string, page: number, validityPage: number, search: string, status: string) =>
      ['admin', 'therapist', id, 'subscriptions', page, validityPage, search, status] as const,
    therapistQuota: (id: string, page: number) => ['admin', 'therapist', id, 'quota', page] as const,
    therapistActivity: (id: string, period: string, from: string, to: string) =>
      ['admin', 'therapist', id, 'activity', period, from, to] as const,
    patients: (filters: { search: string; therapist: string; caseStatus: string; accountStatus: string; page: number }) =>
      ['admin', 'patients', filters] as const,
    patient: (id: string) => ['admin', 'patient', id] as const,
    exercises: (filters: { search: string; bodyArea: string; difficulty: string; activeStatus: string; defaultFilter: string; page: number }) =>
      ['admin', 'exercises', filters] as const,
    exerciseOptions: ['admin', 'exercises', 'options'] as const,
    exercise: (id: string) => ['admin', 'exercise', id] as const,
    exerciseUsage: (id: string, page: number, search: string, therapist: string) =>
      ['admin', 'exercise', id, 'usage', page, search, therapist] as const,
    exerciseImport: (search: string) => ['admin', 'exercise-import', search] as const,
    templates: ['admin', 'templates'] as const,
    templateOptions: ['admin', 'templates', 'options'] as const,
    subscriptionPlans: (status: string, billing: string) => ['admin', 'subscription-plans', status, billing] as const,
    subscriptionPlanPreview: ['admin', 'subscription-plans', 'preview'] as const,
    planDetails: (id: string, type: string, status: string) => ['admin', 'plan-details', id, type, status] as const,
    billing: (filters: { search: string; status: string; plan: string; order: string; page: number }) =>
      ['admin', 'billing', filters] as const,
    whishPay: (externalId: string) => ['admin', 'whish-pay', externalId] as const,
    companyExpenses: (filters: { category: string; preset: string; dateFrom: string; dateTo: string; page: number }) =>
      ['admin', 'company-expenses', filters] as const,
    analytics: (filters: { period: string; dateFrom: string; dateTo: string; compare: boolean; plan: string; therapist: string }) =>
      ['admin', 'analytics', filters] as const,
    contactSubmissions: (filters: { search: string; enquiry: string; datePreset: string; dateFrom: string; dateTo: string; page: number }) =>
      ['admin', 'contact-submissions', filters] as const,
    storage: (search: string) => ['admin', 'storage', search] as const,
    systemActivity: (filters: { search: string; panel: string; action: string; actor: string; entity: string; datePreset: string; dateFrom: string; dateTo: string; perPage: number; cursor: string }) =>
      ['admin', 'system-activity', filters] as const,
    systemErrors: (filters: { search: string; page: number }) => ['admin', 'system-errors', filters] as const,
    settings: ['admin', 'settings'] as const,
    seeds: ['admin', 'seeds'] as const,
    blogCategories: (search: string) => ['admin', 'blog-categories', search] as const,
    blogCategory: (id: string) => ['admin', 'blog-categories', id] as const,
    blogPosts: (filters: { search: string; status: string; locale: string; category: string; page: number }) =>
      ['admin', 'blog-posts', filters] as const,
    blogPost: (id: string) => ['admin', 'blog-posts', id] as const,
    blogPostOptions: ['admin', 'blog-posts', 'options'] as const,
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
