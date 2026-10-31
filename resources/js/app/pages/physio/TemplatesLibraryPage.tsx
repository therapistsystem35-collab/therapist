import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Alert, Badge, Button, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchTemplates } from '../../lib/physio/libraryApi';
import { ensureSurveyJs } from '../../lib/survey/ensureSurveyJs';

export function TemplatesLibraryPage() {
    const query = useQuery({
        queryKey: ['physio', 'templates'],
        queryFn: fetchTemplates,
    });
    const [designerReady, setDesignerReady] = useState(false);
    const [designerError, setDesignerError] = useState<string | null>(null);

    return (
        <div className="space-y-4">
            <PageHeader
                title="Templates"
                description="Custom form templates. Open the SurveyJS designer for edits."
                actions={
                    <Button
                        type="button"
                        onClick={() => {
                            setDesignerError(null);
                            void ensureSurveyJs()
                                .then(() => setDesignerReady(true))
                                .catch((error: unknown) => {
                                    setDesignerError(
                                        error instanceof Error ? error.message : 'Failed to load SurveyJS',
                                    );
                                });
                        }}
                    >
                        Open designer
                    </Button>
                }
            />
            {query.isLoading ? <Loading label="Loading templates…" /> : null}
            {query.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not load templates">
                    {query.error.message}
                </Alert>
            ) : null}
            {designerError ? (
                <Alert tone="danger" title="Designer unavailable">
                    {designerError}
                </Alert>
            ) : null}
            {designerReady ? (
                <Alert tone="info" title="Designer ready">
                    SurveyJS assets loaded. Create or edit templates via the fill/assign flows on a case, or
                    extend this modal in a follow-up slice with schema persistence.
                </Alert>
            ) : null}
            <ul className="space-y-2">
                {(query.data ?? []).map((template) => (
                    <li
                        key={template.id}
                        className="flex items-center justify-between gap-2 rounded-tl-lg border border-tl-border bg-tl-surface px-3 py-2"
                    >
                        <div>
                            <p className="font-medium text-tl-text">{template.name}</p>
                            <p className="text-xs text-tl-muted">
                                {template.owner_user_id ? 'Custom' : 'System'}
                            </p>
                        </div>
                        <Badge tone={template.is_active ? 'success' : 'neutral'}>
                            {template.is_active ? 'Active' : 'Inactive'}
                        </Badge>
                    </li>
                ))}
            </ul>
        </div>
    );
}
