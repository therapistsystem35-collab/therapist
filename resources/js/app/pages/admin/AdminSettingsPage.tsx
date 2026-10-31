import { PageHeader } from '../../components/ui';
import { ProfileForm } from '../../components/settings/ProfileForm';
import { SecuritySettingsSection } from '../../components/settings/SecuritySettingsSection';
import { Link } from 'react-router-dom';

export function AdminSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Account profile, security, and platform operations."
                actions={
                    <Link to="/admin/ops/settings" className="text-sm text-tl-accent hover:underline">
                        Platform settings
                    </Link>
                }
            />
            <ProfileForm mode="admin" />
            <SecuritySettingsSection />
        </div>
    );
}
