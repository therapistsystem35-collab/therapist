import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '../../../components/form/Checkbox';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';
import { toast } from '../../../lib/toast/toast';

export function LibraryPanel({ enabled }: { enabled: boolean }) {
  const client = useQueryClient();
  const toggle = useMutation({
    mutationFn: async (next: boolean) => api.put('/physio/settings/library', { enabled: next }),
    onSuccess: async (_result, next) => {
      toast({ title: next ? 'Default exercise library turned on.' : 'Default exercise library turned off.', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not update the library', status: 'danger' }),
  });

  return (
    <div>
      <div>
        <article>
          <header>
            <h2>Exercise library</h2>
            <p>Choose which exercises appear when you assign them to patients.</p>
          </header>
          <div>
            <div>
              <div>
                <p id="stg-default-library-label">Use the default exercise library</p>
                <p id="stg-default-library-help">Show the built-in exercises alongside your own.</p>
              </div>
              <label>
                <Checkbox role="switch" aria-labelledby="stg-default-library-label" aria-describedby="stg-default-library-help" checked={enabled} disabled={toggle.isPending} onChange={(event) => toggle.mutate(event.target.checked)} />
                <span />
              </label>
            </div>
          </div>
        </article>
        <article>
          <header>
            <h2>How it works</h2>
            <p>What the switch changes, and what it never touches.</p>
          </header>
          <div>
            <ul>
              <li><span>Switched off</span> Default exercises are hidden from your library and the assign picker, except ones you activate individually.</li>
              <li><span>Never affected</span> Your own exercises and existing patient sessions.</li>
              <li><span>Remembered</span> Exercises you deactivated one by one stay deactivated when you turn the library back on.</li>
            </ul>
            <div>
              <PanelLink to="/physio-dashboard/exercises"><span>Open exercise library</span></PanelLink>
            </div>
          </div>
        </article>
      </div>
    </div>
  
  );
}
