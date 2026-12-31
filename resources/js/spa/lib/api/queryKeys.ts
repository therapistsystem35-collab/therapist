const physioPatient = (patientId: string) => ['physio', 'patient', patientId] as const;

/** TanStack Query keys, one namespace per panel. Add keys as endpoints are built. */
export const queryKeys = {
  me: ['me'] as const,
  /** Shell data per panel (sidebar, header, search) — lib/shell/useShell. */
  shell: (panel: string) => ['shell', panel] as const,
  /** Prefix of every notification key (lib/api/shared/notifications.ts): the inbox pages and every unread badge. */
  notificationsRoot: ['notifications'] as const,
  /** Sidebar Notifications badge, any panel. */
  unreadCount: (panel: string) => ['notifications', 'unread-count', panel] as const,
  notifications: (filters: { tab: string; range: string; from: string; to: string; search: string; page: number }) =>
    ['notifications', 'inbox', filters] as const,
  admin: {
    /** Prefix of every contact-submission key (lib/api/admin/contactSubmissions.ts); the sidebar badge count is under it. */
    contactSubmissionsRoot: ['admin', 'contact-submissions'] as const,
    contactSubmissionsUnviewed: ['admin', 'contact-submissions', 'unviewed-count'] as const,
    /** Admin home keys (lib/api/admin/dashboard.ts) share `['admin', 'dashboard']`; the area only reads. */
    dashboard: ['admin', 'dashboard', 'home'] as const,
    onlineAccounts: (adminIds: number[], therapistIds: number[]) =>
      ['admin', 'dashboard', 'online-accounts', adminIds, therapistIds] as const,
    /** Prefix of every admin-account key: invalidating it refreshes every page of the list. */
    adminsRoot: ['admin', 'admins'] as const,
    admins: (page: number) => ['admin', 'admins', page] as const,
    /** Prefix of every broadcast key (lib/api/admin/broadcast.ts). */
    broadcastRoot: ['admin', 'broadcast'] as const,
    broadcastPlans: ['admin', 'broadcast', 'plans'] as const,
    broadcastUsers: (term: string, exclude: string[]) => ['admin', 'broadcast', 'users', term, exclude] as const,
    broadcastPreview: (audience: string, planId: string, userIds: string[]) =>
      ['admin', 'broadcast', 'preview', audience, planId, userIds] as const,
    /** Prefix of every therapist key (lib/api/admin/therapists.ts): invalidating it refreshes the directory and every tab. */
    therapistsRoot: ['admin', 'therapists'] as const,
    therapists: (filters: { search: string; status: string; planId: string; ending: string; page: number }) =>
      ['admin', 'therapists', 'list', filters] as const,
    therapistOptions: ['admin', 'therapists', 'options'] as const,
    therapist: (id: string) => ['admin', 'therapists', 'detail', id] as const,
    therapistSubscriptions: (id: string, page: number, search: string, status: string, validityPage = 1) =>
      ['admin', 'therapists', 'detail', id, 'subscriptions', page, search, status, validityPage] as const,
    therapistQuota: (id: string, page: number) => ['admin', 'therapists', 'detail', id, 'quota', page] as const,
    therapistActivity: (id: string, period: string, from: string, to: string) =>
      ['admin', 'therapists', 'detail', id, 'activity', period, from, to] as const,
    /** Prefix of every patient key (lib/api/admin/patients.ts): the directory, the add-patient lookups and every detail. */
    patientsRoot: ['admin', 'patients'] as const,
    patients: (filters: { search: string; therapist: string; caseStatus: string; accountStatus: string; page: number }) =>
      ['admin', 'patients', 'list', filters] as const,
    patientTherapists: (term: string) => ['admin', 'patients', 'therapists', term] as const,
    patient: (id: string) => ['admin', 'patients', 'detail', id] as const,
    patientDeletion: (id: string) => ['admin', 'patients', 'deletion', id] as const,
    /** Prefix of every exercise key (lib/api/admin/exercises.ts), the library import page included. */
    exercisesRoot: ['admin', 'exercises-area'] as const,
    exercises: (filters: { search: string; bodyArea: string; difficulty: string; activeStatus: string; defaultFilter: string }) =>
      ['admin', 'exercises-area', 'list', filters] as const,
    exerciseOptions: ['admin', 'exercises-area', 'options'] as const,
    exercise: (id: string) => ['admin', 'exercises-area', 'detail', id] as const,
    exerciseUsage: (id: string, filters: { page: number; search: string; therapist: string }) =>
      ['admin', 'exercises-area', 'detail', id, 'usage', filters] as const,
    exerciseImport: (search: string) => ['admin', 'exercises-area', 'import', search] as const,
    templates: ['admin', 'templates'] as const,
    templateOptions: ['admin', 'templates', 'options'] as const,
    /** Prefix of every subscription-plan key: invalidating it refreshes the list, the preview and plan details. */
    subscriptionPlansRoot: ['admin', 'subscription-plans'] as const,
    subscriptionPlans: (status: string, billing: string) => ['admin', 'subscription-plans', 'list', status, billing] as const,
    subscriptionPlanPreview: ['admin', 'subscription-plans', 'preview'] as const,
    planDetails: (id: string, type: string, status: string, subscriptionsPage: number) =>
      ['admin', 'subscription-plans', 'details', id, type, status, subscriptionsPage] as const,
    /** Prefix of every billing and Whish Pay key (lib/api/admin/billing.ts). */
    billingRoot: ['admin', 'billing'] as const,
    billing: (filters: { search: string; status: string; plan: string; order: string; page: number }) =>
      ['admin', 'billing', 'list', filters] as const,
    whishPay: (externalId: string) => ['admin', 'billing', 'whish-pay', externalId] as const,
    /** Prefix of every company-expense key (lib/api/admin/companyExpenses.ts). */
    companyExpensesRoot: ['admin', 'company-expenses'] as const,
    companyExpenses: (filters: { category: string; preset: string; dateFrom: string; dateTo: string; page: number }) =>
      ['admin', 'company-expenses', 'list', filters] as const,
    /** Analytics keys (lib/api/admin/analytics.ts) share `['admin', 'analytics']`; the area only reads. */
    analyticsMeta: (filters: { period: string; dateFrom: string; dateTo: string; compare: boolean; plan: string; therapist: string }) =>
      ['admin', 'analytics', 'meta', filters] as const,
    analyticsSection: (section: string, filters: { period: string; dateFrom: string; dateTo: string; compare: boolean; plan: string; therapist: string }) =>
      ['admin', 'analytics', 'section', section, filters] as const,
    analyticsTherapists: (term: string) => ['admin', 'analytics', 'therapists', term] as const,
    /** lib/api/admin/aiUsage.ts; the area only reads. */
    aiUsage: (filters: { period: string; dateFrom: string; dateTo: string; label: string; status: string; page: number }) =>
      ['admin', 'ai-usage', 'overview', filters] as const,
    /** Prefix of every AI brief limit key (lib/api/admin/caseBriefLimits.ts). */
    aiBriefLimitsRoot: ['admin', 'ai-brief-limits'] as const,
    aiBriefLimits: (filters: { search: string; status: string; page: number }) =>
      ['admin', 'ai-brief-limits', 'list', filters] as const,
    /** Prefix of every lead key (lib/api/admin/leads.ts). */
    leadsRoot: ['admin', 'leads'] as const,
    leads: (filters: {
      search: string;
      status: string;
      source: string;
      type: string;
      region: string;
      batch: string;
      contact: string;
      overdue: boolean;
      newThisWeek: boolean;
      sort: string;
      direction: string;
      perPage: number;
      page: number;
    }) => ['admin', 'leads', 'list', filters] as const,
    contactSubmissions: (filters: { search: string; enquiry: string; datePreset: string; dateFrom: string; dateTo: string; page: number }) =>
      ['admin', 'contact-submissions', 'list', filters] as const,
    /** Prefix of every system key (lib/api/admin/system.ts): errors, activity, seeds and storage. */
    systemRoot: ['admin', 'system'] as const,
    storage: (search: string, page: number) => ['admin', 'system', 'storage', search, page] as const,
    systemActivity: (filters: { search: string; panel: string; action: string; actor: string; entity: string; datePreset: string; dateFrom: string; dateTo: string; perPage: number; cursor: string }) =>
      ['admin', 'system', 'activity', filters] as const,
    systemErrors: (filters: { search: string; page: number }) => ['admin', 'system', 'errors', filters] as const,
    /** Prefix of every WhatsApp Messages key (lib/api/admin/whatsappMessages.ts). */
    whatsappMessagesRoot: ['admin', 'whatsapp-messages'] as const,
    whatsappMessages: (filters: { search: string; status: string; therapist: string; type: string; reason: string; source: string; period: string; from: string; to: string; perPage: number; page: number }) =>
      ['admin', 'whatsapp-messages', 'list', filters] as const,
    whatsappMessage: (id: string) => ['admin', 'whatsapp-messages', 'message', id] as const,
    /** Prefix of every system settings key (lib/api/admin/systemSettings.ts). */
    settingsRoot: ['admin', 'settings'] as const,
    settings: ['admin', 'settings', 'form'] as const,
    seeds: ['admin', 'system', 'seeds'] as const,
    /** Prefix of every blog key (lib/api/admin/blog.ts): every blog write invalidates it. */
    blogRoot: ['admin', 'blog'] as const,
    blogCategories: (search: string) => ['admin', 'blog', 'categories', search] as const,
    blogCategory: (id: string) => ['admin', 'blog', 'category', id] as const,
    blogAuthors: (search: string) => ['admin', 'blog', 'authors', search] as const,
    blogAuthor: (id: string) => ['admin', 'blog', 'author', id] as const,
    blogPosts: (filters: { search: string; status: string; locale: string; category: string; page: number }) =>
      ['admin', 'blog', 'posts', filters] as const,
    blogPost: (id: string) => ['admin', 'blog', 'post', id] as const,
    blogPostOptions: ['admin', 'blog', 'post-options'] as const,
    /** Prefix of every assessment dictionary key (lib/api/admin/assessmentDictionary.ts): every write invalidates it. */
    assessmentDictionaryRoot: ['admin', 'assessment-dictionary'] as const,
    assessmentCategories: ['admin', 'assessment-dictionary', 'categories'] as const,
    assessmentFolder: (id: string) => ['admin', 'assessment-dictionary', 'folder', id] as const,
    assessmentFiles: (filters: { search: string; category: string; page: number }) =>
      ['admin', 'assessment-dictionary', 'files', filters] as const,
  },
  physio: {
    briefUsage: ['physio', 'brief-usage'] as const,
    /** The case page tabs this therapist switched off (lib/api/physio/caseTabs.ts). */
    caseTabs: ['physio', 'case-tabs'] as const,
    /** The read-only Library (lib/api/physio/library.ts): the category tree, a category's files, a search. */
    libraryCategories: ['physio', 'library', 'categories'] as const,
    libraryFiles: (params: { category: string; search: string }) => ['physio', 'library', 'files', params] as const,
    popups: ['physio', 'popups'] as const,
    /** Prefix of every appointments key (lib/api/physio/appointments.ts): invalidating it refreshes the calendar search, the booking requests and every patient's visits. */
    appointmentsRoot: ['physio', 'appointments'] as const,
    patientAppointments: (patientId: string) => ['physio', 'appointments', 'chain', patientId] as const,
    appointmentContext: (id: string) => ['physio', 'appointments', 'context', id] as const,
    calendarPatients: (term: string) => ['physio', 'appointments', 'calendar-patients', term] as const,
    bookingRequests: ['physio', 'appointments', 'booking-requests'] as const,
    /** Prefix of every subscription key (lib/api/physio/subscription.ts): checkout and cancel invalidate it. */
    subscriptionRoot: ['physio', 'subscription'] as const,
    subscription: ['physio', 'subscription', 'overview'] as const,
    /** Prefix of every settings key (lib/api/physio/settings.ts): every settings write invalidates it. */
    settingsRoot: ['physio', 'settings'] as const,
    settings: ['physio', 'settings', 'overview'] as const,
    settingsCategories: (type: string) => ['physio', 'settings', 'categories', type] as const,
    settingsBooking: ['physio', 'settings', 'booking'] as const,
    subscriptionHistory: (page: number, order: string, date: string, recordType: string) =>
      ['physio', 'subscription', 'history', page, order, date, recordType] as const,
    /** Prefix of every exercise key (lib/api/physio/exercises.ts): invalidating it refreshes the library, details and usage. */
    exercisesRoot: ['physio', 'exercises-area'] as const,
    exercises: (filters: { q: string; library_source: string; body_area: string; target_muscle: string; difficulty: string; active_status: string; sort: string }) =>
      ['physio', 'exercises-area', 'list', filters] as const,
    exercise: (id: string) => ['physio', 'exercises-area', 'detail', id] as const,
    exerciseUsage: (id: string, filters: { page: number; search: string; patientId: string; injuryId: string; preset: string; from: string; to: string }) =>
      ['physio', 'exercises-area', 'detail', id, 'usage', filters] as const,
    /** lib/api/physio/dashboard.ts; the area only reads. */
    dashboard: ['physio', 'dashboard', 'home'] as const,
    /** lib/api/physio/reminders.ts; the area only reads. */
    reminders: (filters: { tab: string; q: string; status: string; range: string; page: number }) =>
      ['physio', 'reminders', filters] as const,
    /** Prefix of every income statement key (lib/api/physio/income.ts): the currency switch invalidates it. */
    incomeRoot: ['physio', 'income'] as const,
    income: (filters: { period: string; dateFrom: string; dateTo: string; cursor: string }) =>
      ['physio', 'income', filters] as const,
    /** lib/api/physio/analysis.ts; the area only reads. */
    analysis: (filters: { period: string; dateFrom: string; dateTo: string }) =>
      ['physio', 'analysis', filters] as const,
    /** Prefix of every template key (lib/api/physio/templates.ts): the library, the editor and the responses tab. */
    templatesRoot: ['physio', 'templates'] as const,
    templates: ['physio', 'templates', 'library'] as const,
    templateEditor: (id: string) => ['physio', 'templates', 'editor', id] as const,
    /** The live preview of unsaved editor rows, keyed by the rows themselves. */
    templatePreview: (body: string) => ['physio', 'templates', 'preview', body] as const,
    /** Prefix of every case key (lib/api/physio/cases.ts): every case write invalidates it. */
    casesRoot: ['physio', 'cases'] as const,
    caseDetail: (patientId: string, caseId: string) => ['physio', 'cases', 'detail', patientId, caseId] as const,
    caseSession: (patientId: string, caseId: string, sessionId: string) => ['physio', 'cases', 'session', patientId, caseId, sessionId] as const,
    caseDocuments: (patientId: string, caseId: string) => ['physio', 'cases', 'documents', patientId, caseId] as const,
    /** The ISNCSCI tab (GET …/cases/{case}/isncsci): the case's spinal cord injury exams. */
    caseIsncsci: (patientId: string, caseId: string) => ['physio', 'cases', 'isncsci', patientId, caseId] as const,
    /** The ICF tab (GET …/cases/{case}/icf): the case's ICF charts and the fields a chart can prefill from. */
    caseIcf: (patientId: string, caseId: string) => ['physio', 'cases', 'icf', patientId, caseId] as const,
    /** The Progress tab (GET …/cases/{case}/progress): pain, ROM and strength series. */
    caseProgress: (patientId: string, caseId: string) => ['physio', 'cases', 'progress', patientId, caseId] as const,
    caseTemplateEntry: (patientId: string, caseId: string, entryId: string) => ['physio', 'cases', 'template-entry', patientId, caseId, entryId] as const,
    caseBrief: (patientId: string, caseId: string) => ['physio', 'cases', 'brief', patientId, caseId] as const,
    caseBriefDiff: (patientId: string, caseId: string) => ['physio', 'cases', 'brief-diff', patientId, caseId] as const,
    caseBriefEntry: (patientId: string, caseId: string, briefId: string) => ['physio', 'cases', 'brief-entry', patientId, caseId, briefId] as const,
    caseSuggestions: ['physio', 'cases', 'suggestions'] as const,
    /**
     * Prefix of every key about one patient (lib/api/physio/patientProfile.ts, patientRecord.ts): the
     * profile, its files, no-shows, subjective info and medical history. Every write about the patient,
     * from any area, invalidates it.
     */
    patientRoot: physioPatient,
    patientProfile: (patientId: string) => [...physioPatient(patientId), 'profile'] as const,
    profileFiles: (patientId: string) => [...physioPatient(patientId), 'profile-files'] as const,
    bookingStrikes: (patientId: string) => [...physioPatient(patientId), 'booking-strikes'] as const,
    subjective: (patientId: string) => [...physioPatient(patientId), 'subjective'] as const,
    medicalHistory: (patientId: string) => [...physioPatient(patientId), 'medical-history'] as const,
    /** Under templatesRoot. */
    templateResponses: (templateId: string) => ['physio', 'templates', 'responses', templateId] as const,
    templateResponse: (templateId: string, entryId: string) => ['physio', 'templates', 'responses', templateId, entryId] as const,
    /** Prefix of every patients list key (lib/api/physio/patients.ts): add, link and pin writes invalidate it. */
    patientsRoot: ['physio', 'patients'] as const,
    /** Under patientsRoot, so a patient write also refreshes the recent list. */
    recentPatients: ['physio', 'patients', 'recent'] as const,
    patients: (filters: { q: string; case: string; account: string; practice: string; cursor: string }) =>
      ['physio', 'patients', filters] as const,
  },
  patient: {
    /** Prefix of every profile key (lib/api/patient/profile.ts): every profile write invalidates it. */
    profileRoot: ['patient', 'profile'] as const,
    profile: (patientId: string | null) => ['patient', 'profile', patientId] as const,
    /** Prefix of the home and each therapist relationship (lib/api/patient/home.ts): approve and decline invalidate it. */
    homeRoot: ['patient', 'home'] as const,
    home: ['patient', 'home', 'overview'] as const,
    therapist: (patientId: string) => ['patient', 'home', 'therapist', patientId] as const,
    /** Case keys (lib/api/patient/cases.ts) share `['patient', 'case']`; the area only reads and queues exports. */
    case: (injuryId: string) => ['patient', 'case', injuryId] as const,
    caseExercises: (injuryId: string, sessionId: string) => ['patient', 'case', injuryId, 'exercises', sessionId] as const,
    /** Prefix of every booking key (lib/api/patient/booking.ts): booking and cancelling invalidate it. */
    bookingRoot: ['patient', 'booking'] as const,
    bookingOptions: ['patient', 'booking', 'options'] as const,
    bookingDays: (therapistId: string, locationId: string) => ['patient', 'booking', 'days', therapistId, locationId] as const,
    bookingSlots: (therapistId: string, locationId: string, date: string) =>
      ['patient', 'booking', 'slots', therapistId, locationId, date] as const,
    bookingMine: ['patient', 'booking', 'mine'] as const,
  },
};
