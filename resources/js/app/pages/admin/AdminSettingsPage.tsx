import { PageHeader } from '../../components/ui';
import { ProfileForm } from '../../components/settings/ProfileForm';

export function AdminSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Account profile. Platform toggles stay in Filament for now."
            />
            <ProfileForm mode="admin" />
        </div>
    );
}
