import { PageHeader } from '../../components/ui';
import { ProfileForm } from '../../components/settings/ProfileForm';

export function PatientSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Your account profile. Clinical portal details land in a later batch."
            />
            <ProfileForm mode="identity" />
        </div>
    );
}
