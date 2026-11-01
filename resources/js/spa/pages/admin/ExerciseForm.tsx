import { Checkbox } from '../../components/form/Checkbox';
import { Input } from '../../components/form/Input';
import { RadioGroup } from '../../components/form/RadioGroup';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';

export type ExerciseOptions = {
  therapists: Array<{ id: string; label: string }>;
  body_areas: string[];
  difficulties: string[];
  target_muscles: string[];
  not_specified: string;
};

export type ExerciseFields = {
  name: string;
  desc: string;
  instructions: string;
  video_url: string;
  target_munscle: string;
  body_area: string;
  difficulety_klevel: string;
  equipment_needed: string;
  creater_type: string;
  creater_therapist_id: string;
  creater_other_label: string;
  is_active: boolean;
  is_default: boolean;
};

export const blankExerciseFields = (notSpecified = 'Not specified'): ExerciseFields => ({
  name: '',
  desc: '',
  instructions: '',
  video_url: '',
  target_munscle: notSpecified,
  body_area: notSpecified,
  difficulety_klevel: notSpecified,
  equipment_needed: '',
  creater_type: 'me',
  creater_therapist_id: '',
  creater_other_label: '',
  is_active: true,
  is_default: true,
});

export function ExerciseForm({
  idPrefix,
  fields,
  options,
  errors,
  mode,
  onChange,
}: {
  idPrefix: string;
  fields: ExerciseFields;
  options: ExerciseOptions;
  errors: Record<string, string>;
  mode: 'create' | 'edit';
  onChange: (next: ExerciseFields) => void;
}) {
  const set = (patch: Partial<ExerciseFields>) => onChange({ ...fields, ...patch });
  const choice = (key: 'target_munscle' | 'body_area' | 'difficulety_klevel', values: string[]) => (
    <Select id={`${idPrefix}-${key}`} invalid={errors[key] !== undefined} value={fields[key]} onChange={(event) => set({ [key]: event.target.value })}>
      <option value={options.not_specified}>Not specified</option>
      {values.map((value) => <option key={value} value={value}>{value}</option>)}
    </Select>
  );

  return (
    <>
      <div className="tm-section">
        <p className="tm-section__title">Exercise details</p>
        <div className="tm-grid">
          <div className="tm-field tm-field--full">
            <label className="tm-label" htmlFor={`${idPrefix}-name`}>Name <span className="tm-required">*</span></label>
            <Input id={`${idPrefix}-name`} invalid={errors.name !== undefined} value={fields.name} required maxLength={255} onChange={(event) => set({ name: event.target.value })} />
            {errors.name && <span className="tm-error">{errors.name}</span>}
          </div>
          <div className="tm-field tm-field--full">
            <label className="tm-label" htmlFor={`${idPrefix}-desc`}>Description</label>
            <Textarea id={`${idPrefix}-desc`} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
            {errors.desc && <span className="tm-error">{errors.desc}</span>}
          </div>
          <div className="tm-field tm-field--full">
            <label className="tm-label" htmlFor={`${idPrefix}-instructions`}>Instructions</label>
            <Textarea id={`${idPrefix}-instructions`} rows={3} value={fields.instructions} onChange={(event) => set({ instructions: event.target.value })} />
          </div>
          <div className="tm-field tm-field--full">
            <label className="tm-label" htmlFor={`${idPrefix}-video`}>Video URL</label>
            <Input id={`${idPrefix}-video`} type="url" placeholder="https://…" value={fields.video_url} onChange={(event) => set({ video_url: event.target.value })} />
            {errors.video_url && <span className="tm-error">{errors.video_url}</span>}
          </div>
          <div className="tm-field">
            <label className="tm-label" htmlFor={`${idPrefix}-target_munscle`}>Target muscle</label>
            {choice('target_munscle', options.target_muscles)}
          </div>
          <div className="tm-field">
            <label className="tm-label" htmlFor={`${idPrefix}-body_area`}>Body area</label>
            {choice('body_area', options.body_areas)}
          </div>
          <div className="tm-field">
            <label className="tm-label" htmlFor={`${idPrefix}-difficulety_klevel`}>Difficulty level</label>
            {choice('difficulety_klevel', options.difficulties)}
          </div>
          <div className="tm-field tm-field--full">
            <label className="tm-label" htmlFor={`${idPrefix}-equipment`}>Equipment</label>
            <Input id={`${idPrefix}-equipment`} value={fields.equipment_needed} onChange={(event) => set({ equipment_needed: event.target.value })} />
          </div>
        </div>
      </div>
      <div className="tm-section">
        <p className="tm-section__title">Creater / owner</p>
        <div className="exercises-page__modal-radio-stack">
          <RadioGroup
            name={`${idPrefix}-creater`}
            value={fields.creater_type}
            options={[
              { value: 'me', label: <span className="exercises-page__modal-radio-text">Me</span> },
              { value: 'therapist', label: <span className="exercises-page__modal-radio-text">Therapist</span> },
              ...(mode === 'edit' && fields.creater_other_label !== ''
                ? [{ value: 'other', label: <><span className="exercises-page__modal-radio-text">Keep current link</span><span className="exercises-page__modal-radio-hint">{fields.creater_other_label}</span></> }]
                : []),
            ]}
            onChange={(value) => {
              if (value === 'me') set({ creater_type: 'me', is_default: true, creater_therapist_id: '' });
              else if (value === 'therapist') set({ creater_type: 'therapist', is_default: false });
              else set({ creater_type: 'other' });
            }}
          />
        </div>
        {errors.creater_type && <span className="tm-error">{errors.creater_type}</span>}
        {fields.creater_type === 'therapist' && (
          <div className="tm-field tm-field--full">
            <label className="tm-label" htmlFor={`${idPrefix}-therapist`}>Therapist</label>
            <Select id={`${idPrefix}-therapist`} required value={fields.creater_therapist_id} onChange={(event) => set({ creater_therapist_id: event.target.value })}>
              <option value="">Select a therapist…</option>
              {options.therapists.map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
            </Select>
            {options.therapists.length === 0 && <p className="tm-hint">No therapist accounts found. Add a therapist user first.</p>}
            {errors.creater_therapist_user_id && <span className="tm-error">{errors.creater_therapist_user_id}</span>}
          </div>
        )}
      </div>
      <div className="tm-section">
        <p className="tm-section__title">Visibility and library</p>
        <div className="exercises-page__modal-check">
          <Checkbox label={<span className="exercises-page__modal-check-text">Active</span>} checked={fields.is_active} onChange={(event) => set({ is_active: event.target.checked })} />
        </div>
        <p className="exercises-page__modal-check-hint">Default library: {fields.is_default ? 'Yes' : 'No'}. Auto: on for you, off for therapist.</p>
      </div>
    </>
  );
}
