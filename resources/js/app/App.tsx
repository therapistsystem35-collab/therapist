import { Navigate, Route, Routes } from 'react-router-dom';
import { AuthGate } from './components/auth/AuthGate';
import { RequireAuth } from './components/auth/RequireAuth';
import { RequireRole } from './components/auth/RequireRole';
import { AppShell } from './components/AppShell';
import { useAuth } from './lib/auth/AuthContext';
import { resolveHome } from './lib/routing';
import { AdminAnalyticsPage } from './pages/admin/AnalyticsPage';
import { AdminHomePage } from './pages/admin/AdminHomePage';
import { AdminOpsPage } from './pages/admin/AdminOpsPage';
import { AdminPatientsListPage } from './pages/admin/PatientsListPage';
import { AdminSettingsPage } from './pages/admin/AdminSettingsPage';
import { PatientDetailPage as AdminPatientDetailPage } from './pages/admin/PatientDetailPage';
import { TherapistDetailPage } from './pages/admin/TherapistDetailPage';
import { TherapistsListPage } from './pages/admin/TherapistsListPage';
import { LoginPage } from './pages/LoginPage';
import { PatientCasePage } from './pages/patient/PatientCasePage';
import { PatientHomePage } from './pages/patient/PatientHomePage';
import { PatientSettingsPage } from './pages/patient/PatientSettingsPage';
import { PatientTherapistPage } from './pages/patient/PatientTherapistPage';
import { AnalyticsPage } from './pages/physio/AnalyticsPage';
import { AppointmentsPage } from './pages/physio/AppointmentsPage';
import { CaseOverviewPage } from './pages/physio/CaseOverviewPage';
import { ExercisesLibraryPage } from './pages/physio/ExercisesLibraryPage';
import { IncomeStatementPage } from './pages/physio/IncomeStatementPage';
import { MedicalHistoryPage } from './pages/physio/MedicalHistoryPage';
import { PatientAppointmentsPage } from './pages/physio/PatientAppointmentsPage';
import { PatientCasesPage } from './pages/physio/PatientCasesPage';
import { PatientProfilePage } from './pages/physio/PatientProfilePage';
import { PhysioHomePage } from './pages/physio/PhysioHomePage';
import { PatientsListPage } from './pages/physio/PatientsListPage';
import { PhysioSettingsPage } from './pages/physio/PhysioSettingsPage';
import { PhysioSubscriptionPage } from './pages/physio/PhysioSubscriptionPage';
import { SessionWorkspacePage } from './pages/physio/SessionWorkspacePage';
import { TemplatesLibraryPage } from './pages/physio/TemplatesLibraryPage';
import { NotificationsPage } from './pages/shared/NotificationsPage';
import { TwoFactorChallengePage } from './pages/TwoFactorChallengePage';

function IndexRedirect() {
    const { home, user } = useAuth();

    return (
        <AuthGate loadingLabel="Loading…">
            <Navigate to={resolveHome(home, user)} replace />
        </AuthGate>
    );
}

export function App() {
    return (
        <Routes>
            <Route element={<AppShell />}>
                <Route path="login" element={<LoginPage />} />
                <Route path="two-factor" element={<TwoFactorChallengePage />} />

                <Route element={<RequireAuth />}>
                    <Route index element={<IndexRedirect />} />

                    <Route element={<RequireRole roles={['admin']} />}>
                        <Route path="admin" element={<AdminHomePage />} />
                        <Route path="admin/therapists" element={<TherapistsListPage />} />
                        <Route path="admin/therapists/:therapistId" element={<TherapistDetailPage />} />
                        <Route path="admin/patients" element={<AdminPatientsListPage />} />
                        <Route path="admin/patients/:patientId" element={<AdminPatientDetailPage />} />
                        <Route path="admin/analytics" element={<AdminAnalyticsPage />} />
                        <Route path="admin/ops/:section" element={<AdminOpsPage />} />
                        <Route path="admin/notifications" element={<NotificationsPage />} />
                        <Route path="admin/settings" element={<AdminSettingsPage />} />
                    </Route>

                    <Route element={<RequireRole roles={['therapist']} />}>
                        <Route path="physio" element={<PhysioHomePage />} />
                        <Route path="physio/subscription" element={<PhysioSubscriptionPage />} />
                        <Route path="physio/patients" element={<PatientsListPage />} />
                        <Route path="physio/patients/:patientId" element={<PatientProfilePage />} />
                        <Route
                            path="physio/patients/:patientId/appointments"
                            element={<PatientAppointmentsPage />}
                        />
                        <Route
                            path="physio/patients/:patientId/cases"
                            element={<PatientCasesPage />}
                        />
                        <Route
                            path="physio/patients/:patientId/medical-history"
                            element={<MedicalHistoryPage />}
                        />
                        <Route
                            path="physio/patients/:patientId/cases/:caseId"
                            element={<CaseOverviewPage />}
                        />
                        <Route
                            path="physio/patients/:patientId/cases/:caseId/sessions/:sessionId"
                            element={<SessionWorkspacePage />}
                        />
                        <Route path="physio/appointments" element={<AppointmentsPage />} />
                        <Route path="physio/exercises" element={<ExercisesLibraryPage />} />
                        <Route path="physio/templates" element={<TemplatesLibraryPage />} />
                        <Route path="physio/analytics" element={<AnalyticsPage />} />
                        <Route path="physio/income" element={<IncomeStatementPage />} />
                        <Route path="physio/notifications" element={<NotificationsPage />} />
                        <Route path="physio/settings" element={<PhysioSettingsPage />} />
                    </Route>

                    <Route element={<RequireRole roles={['patient']} />}>
                        <Route path="patient" element={<PatientHomePage />} />
                        <Route
                            path="patient/therapists/:patientId"
                            element={<PatientTherapistPage />}
                        />
                        <Route path="patient/cases/:caseId" element={<PatientCasePage />} />
                        <Route path="patient/notifications" element={<NotificationsPage />} />
                        <Route path="patient/settings" element={<PatientSettingsPage />} />
                    </Route>
                </Route>

                <Route path="*" element={<Navigate to="/" replace />} />
            </Route>
        </Routes>
    );
}
