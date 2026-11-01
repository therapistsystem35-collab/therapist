import type { FormEvent } from 'react';
import { BusyButton } from '../../components/loading/BusyButton';
import { FormModal } from '../../components/modal/FormModal';

export type ExerciseOption = { value: string; label: string };
export type ExerciseFields = {
  name: string;
  desc: string;
  instructions: string;
  video_url: string;
  target_munscle: string;
  body_area: string;
  difficulety_klevel: string;
  equipment_needed: string;
  is_active: boolean;
};

export const blankExerciseFields = (): ExerciseFields => ({
  name: '',
  desc: '',
  instructions: '',
  video_url: '',
  target_munscle: 'Not specified',
  body_area: 'Not specified',
  difficulety_klevel: 'Not specified',
  equipment_needed: '',
  is_active: true,
});

type Props = {
  idPrefix: string;
  fields: ExerciseFields;
  onChange: (fields: ExerciseFields) => void;
  options: { body_areas: ExerciseOption[]; target_muscles: ExerciseOption[]; difficulties: ExerciseOption[] };
  legacy?: Partial<Record<'target_munscle' | 'body_area' | 'difficulety_klevel', string>>;
  errors: Record<string, string>;
  busy: boolean;
  title: string;
  subtitle: string;
  dialogId: string;
  open: boolean;
  onClose: () => void;
  onSubmit: (files: File[]) => void;
  submitLabel: string;
  busyLabel: string;
  withFiles?: boolean;
};

export function ExerciseFormModal({ idPrefix, fields, onChange, options, legacy = {}, errors, busy, title, subtitle, dialogId, open, onClose, onSubmit, submitLabel, busyLabel, withFiles = false }: Props) {
  const set = (patch: Partial<ExerciseFields>) => onChange({ ...fields, ...patch });
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (busy || !event.currentTarget.reportValidity()) return;
    const input = event.currentTarget.querySelector<HTMLInputElement>('input[type=file]');
    onSubmit(input?.files ? Array.from(input.files) : []);
  };

  return (
    <FormModal title={title} subtitle={subtitle} dialogId={dialogId} open={open} locked={busy} onClose={onClose} overlayClass="exercise-create-overlay" modalClass="exercise-create-modal">
      <form onSubmit={submit}>
        <fieldset className="tm-form-body" disabled={busy}>
          <div className="tm-section">
            <p className="tm-section__title">Exercise details</p>
            <div className="tm-grid">
              <div className="tm-field tm-field--full">
                <label htmlFor={`${idPrefix}-name`} className="tm-label">Name <span className="tm-required">*</span></label>
                <input id={`${idPrefix}-name`} type="text" maxLength={255} required className={`tm-input${errors.name ? ' is-invalid' : ''}`} placeholder="Exercise name" autoComplete="off" value={fields.name} onChange={(event) => set({ name: event.target.value })} />
                {errors.name && <span className="tm-error">{errors.name}</span>}
              </div>
              <div className="tm-field tm-field--full">
                <label htmlFor={`${idPrefix}-desc`} className="tm-label">Description</label>
                <textarea id={`${idPrefix}-desc`} rows={3} maxLength={5000} className={`tm-input${errors.desc ? ' is-invalid' : ''}`} placeholder="Short description" value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
                {errors.desc && <span className="tm-error">{errors.desc}</span>}
              </div>
              <Choice id={`${idPrefix}-target`} label="Target muscle" value={fields.target_munscle} error={errors.target_munscle} legacy={legacy.target_munscle} options={options.target_muscles} onChange={(value) => set({ target_munscle: value })} />
              <div className="tm-field">
                <label htmlFor={`${idPrefix}-equipment`} className="tm-label">Equipment</label>
                <input id={`${idPrefix}-equipment`} type="text" maxLength={255} className={`tm-input${errors.equipment_needed ? ' is-invalid' : ''}`} placeholder="e.g. Resistance band" value={fields.equipment_needed} onChange={(event) => set({ equipment_needed: event.target.value })} />
                {errors.equipment_needed && <span className="tm-error">{errors.equipment_needed}</span>}
              </div>
              <Choice id={`${idPrefix}-body`} label="Body area" value={fields.body_area} error={errors.body_area} legacy={legacy.body_area} options={options.body_areas} onChange={(value) => set({ body_area: value })} />
              <Choice id={`${idPrefix}-difficulty`} label="Difficulty" value={fields.difficulety_klevel} error={errors.difficulety_klevel} legacy={legacy.difficulety_klevel} options={options.difficulties} onChange={(value) => set({ difficulety_klevel: value })} />
              <div className="tm-field tm-field--full">
                <label htmlFor={`${idPrefix}-instructions`} className="tm-label">Instructions</label>
                <textarea id={`${idPrefix}-instructions`} rows={5} maxLength={65000} className={`tm-input${errors.instructions ? ' is-invalid' : ''}`} placeholder="Therapist instructions" value={fields.instructions} onChange={(event) => set({ instructions: event.target.value })} />
                {errors.instructions && <span className="tm-error">{errors.instructions}</span>}
              </div>
              <div className="tm-field tm-field--full">
                <label htmlFor={`${idPrefix}-video-url`} className="tm-label">Video URL</label>
                <input id={`${idPrefix}-video-url`} type="url" maxLength={2048} className={`tm-input${errors.video_url ? ' is-invalid' : ''}`} placeholder="https://…" value={fields.video_url} onChange={(event) => set({ video_url: event.target.value })} />
                {errors.video_url && <span className="tm-error">{errors.video_url}</span>}
              </div>
              {withFiles && (
                <div className="tm-field tm-field--full">
                  <label htmlFor={`${idPrefix}-files`} className="tm-label">Attachments</label>
                  <input id={`${idPrefix}-files`} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" multiple className="tm-input" />
                </div>
              )}
              <div className="tm-field tm-field--full">
                <label className="tm-label" htmlFor={`${idPrefix}-active`}>Status</label>
                <label className="exercise-toggle" htmlFor={`${idPrefix}-active`}>
                  <input id={`${idPrefix}-active`} type="checkbox" checked={fields.is_active} onChange={(event) => set({ is_active: event.target.checked })} />
                  <span className="exercise-toggle-track" aria-hidden="true" />
                  <span className="exercise-toggle-label">{fields.is_active ? 'Active' : 'Inactive'}</span>
                </label>
              </div>
            </div>
          </div>
        </fieldset>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" disabled={busy} onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={busy}><BusyButton busy={busy} idleLabel={submitLabel} busyLabel={busyLabel} /></button>
        </div>
      </form>
    </FormModal>
  );
}

function Choice({ id, label, value, error, legacy, options, onChange }: { id: string; label: string; value: string; error?: string; legacy?: string; options: ExerciseOption[]; onChange: (value: string) => void }) {
  return (
    <div className="tm-field">
      <label htmlFor={id} className="tm-label">{label}</label>
      <select id={id} className={`tm-input${error ? ' is-invalid' : ''}`} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="Not specified">Not specified</option>
        {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        {legacy && <option value={legacy}>{legacy}</option>}
      </select>
      {error && <span className="tm-error">{error}</span>}
    </div>
  );
}
