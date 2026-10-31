import { PageHeader } from '../../components/ui';
import { ProfileForm } from '../../components/settings/ProfileForm';

export function PatientSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Account profile. Guardian transfer and appointment reminders stay Filament for now."
            />
            <ProfileForm mode="identity" />
        </div>
    );
}
