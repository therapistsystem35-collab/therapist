import { Fragment, type ReactNode } from 'react';
import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, FooterConfidential, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintBadge } from './components/PrintBadge';
import { PrintDescriptionList } from './components/PrintDescriptionList';
import { PrintTable } from './components/PrintTable';
import { PrintEmpty } from './parts';

/**
 * The full patient record (App\Domains\Patients\Actions\ExportPatientRecordAction): the sections the
 * therapist picked, each null when not asked for. Values come formatted; empty ones as null. Arabic
 * text prints as typed (Chromium shapes it; the old PHP export printed "??????" for some of it).
 */
const text = z.string().nullable();
const rows = <T extends z.ZodRawShape>(shape: T) => z.array(z.object(shape)).nullable();

const caseSchema = z.object({
  title: text,
  status: z.string(),
  statusTone: z.enum(['success', 'warning', 'neutral']),
  bodyArea: text,
  severity: text,
  start: text,
  closed: text,
  type: text,
  cause: text,
  diagnosis: text,
  activities: z.object({ personal: text, work: text, devices: text }),
  notes: text,
  sessions: z.array(
    z.object({
      date: text,
      durationMinutes: z.number().int().nullable(),
      progression: text,
      notes: text,
      exercises: z.array(z.object({ name: text, sets: text, reps: text, notes: text })),
    }),
  ),
  physical: z
    .object({ painLevel: text, inspection: text, palpation: text, romRecorded: z.boolean(), medications: text, functionalLimits: text, sensory: text, ergoGait: text })
    .nullable(),
  lifestyle: z.array(z.object({ activity: text, work: text, sleep: text, diet: text, smoking: text, alcohol: text, notes: text })),
  psychological: z.array(z.object({ stress: text, motivation: text, barriers: text, compliance: text, notes: text })),
  documents: z.array(z.object({ fileName: text, category: text, fileType: text })),
});

export const patientRecordSchema = z.object({
  logo: z.string(),
  generatedAt: z.string(),
  generatedBy: z.string(),
  footerGeneratedAt: z.string(),
  patient: z.object({ name: z.string(), fileNo: text, age: z.number().int().nullable(), gender: z.enum(['male', 'female']).nullable(), phone: text, bloodType: text }),
  truncated: z.boolean(),
  personal: z
    .object({
      nationality: text,
      profession: text,
      maritalStatus: text,
      education: text,
      firstVisit: text,
      email: text,
      dateOfBirth: text,
      familyTel: text,
      mother: text,
      father: text,
      children: text,
      address: text,
      emergencyName: text,
      emergencyRelation: text,
      workplace: text,
      workPhone: text,
      insuranceProvider: text,
      insuranceHolder: text,
      insurancePhone: text,
      bloodType: text,
    })
    .nullable(),
  referral: z.object({ diagnosis: text, familyHistory: text, referredBy: text, referredDate: text, complaint: text, medicalHistory: text, healthStatus: text }).nullable(),
  medications: rows({ name: text, dosage: text, frequency: text, start: text, end: text }),
  medicalHistory: rows({ type: z.enum(['condition', 'allergy']).nullable(), name: text, since: text, notes: text }),
  surgicalHistory: rows({ name: text, date: text, hospital: text, surgeon: text, notes: text }),
  rehabilitation: rows({ condition: text, treatment: text, duration: text, clinic: text, notes: text }),
  cases: z.array(caseSchema).nullable(),
  notes: z
    .object({
      profile: z.object({ date: z.string(), text: z.string() }).nullable(),
      forms: z.array(
        z.object({
          template: text,
          filledAt: text,
          case: text,
          session: text,
          answers: z.array(z.object({ label: text, value: z.string() })),
        }),
      ),
    })
    .nullable(),
});

export type PatientRecordProps = z.infer<typeof patientRecordSchema>;

export const patientRecordFixture: PatientRecordProps = {
  logo: '',
  generatedAt: 'Oct 15, 2026',
  generatedBy: 'Maya Haddad',
  footerGeneratedAt: 'Oct 15, 2026 at 09:00',
  patient: { name: 'Rana علي Saleh', fileNo: 'P-0042', age: 36, gender: 'female', phone: '+961 71 123 456', bloodType: 'O+' },
  truncated: false,
  personal: {
    nationality: 'Lebanese',
    profession: 'Teacher',
    maritalStatus: 'Married',
    education: null,
    firstVisit: 'Jun 30, 2026',
    email: 'rana.saleh@example.test',
    dateOfBirth: 'Mar 04, 1990',
    familyTel: null,
    mother: 'سلمى',
    father: null,
    children: '2',
    address: 'Hamra, Beirut',
    emergencyName: null,
    emergencyRelation: null,
    workplace: null,
    workPhone: null,
    insuranceProvider: null,
    insuranceHolder: null,
    insurancePhone: null,
    bloodType: 'O+',
  },
  referral: { diagnosis: 'Knee sprain', familyHistory: null, referredBy: 'Khoury', referredDate: 'Jun 28, 2026', complaint: 'Knee pain on stairs', medicalHistory: null, healthStatus: null },
  medications: [{ name: 'Ibuprofen', dosage: '400 mg', frequency: 'Twice a day', start: 'Jul 01, 2026', end: null }],
  medicalHistory: [{ type: 'allergy', name: 'Penicillin', since: '01 Jan 2010', notes: null }],
  surgicalHistory: [],
  rehabilitation: [],
  cases: [
    {
      title: 'Left knee rehabilitation',
      status: 'Open',
      statusTone: 'neutral',
      bodyArea: 'Knee',
      severity: 'Moderate',
      start: 'Jul 01, 2026',
      closed: null,
      type: 'Acute',
      cause: 'Football tackle',
      diagnosis: 'التواء في الركبة اليسرى',
      activities: { personal: 'Running', work: null, devices: null },
      notes: 'Quadriceps weakness after the sprain',
      sessions: [{ date: 'Jul 20, 2026', durationMinutes: 45, progression: 'Improving steadily', notes: 'Tolerated the loading well', exercises: [{ name: 'Wall squat hold', sets: null, reps: null, notes: null }] }],
      physical: { painLevel: '6', inspection: 'Visible swelling over lateral malleolus', palpation: null, romRecorded: true, medications: 'Ibuprofen PRN', functionalLimits: null, sensory: null, ergoGait: null },
      lifestyle: [],
      psychological: [],
      documents: [{ fileName: 'mri.pdf', category: 'imaging', fileType: 'pdf' }],
    },
  ],
  notes: {
    profile: { date: 'Oct 15, 2026', text: 'Knee pain on stairs' },
    forms: [{ template: 'Pain assessment', filledAt: 'Jul 20, 2026', case: 'Left knee rehabilitation', session: 'Jul 20, 2026', answers: [{ label: 'Pain level', value: '6' }] }],
  },
};

function SubTitle({ children }: { children: ReactNode }) {
  return <h3 className="mt-3 mb-1.5 text-print-label font-bold uppercase tracking-wider text-muted-foreground">{children}</h3>;
}

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="mt-1.5">
      <div className="mb-0.5 text-print-label text-muted-foreground">{label}</div>
      <div className="grid font-medium text-foreground">{children}</div>
    </div>
  );
}

function InfoGrid({ items }: { items: { key: string; label: string; value: string }[] }) {
  return (
    <div className="mt-1 grid grid-cols-4 gap-x-3">
      {items.map((item) => (
        <div key={item.key} className="border-b border-muted py-2">
          <div className="mb-0.5 text-print-label text-muted-foreground">{item.label}</div>
          <div className="font-medium text-foreground">{item.value}</div>
        </div>
      ))}
    </div>
  );
}

export function PatientRecord(props: PatientRecordProps) {
  const { t } = useT();
  const k = (key: string, replace?: Record<string, string | number>) => t(`print.patient_record.${key}`, replace);
  const dash = t('print.common.dash');
  const or = (value: string | null): string => (value === null || value === '' ? dash : value);
  const patientMeta = [
    t('print.case_report.file_no', { number: or(props.patient.fileNo) }),
    props.patient.age !== null ? t('print.case_report.age', { age: props.patient.age }) : null,
    props.patient.gender !== null ? t(`print.case_report.${props.patient.gender}`) : dash,
    props.patient.phone,
    props.patient.bloodType !== null ? k('blood_type', { type: props.patient.bloodType }) : null,
  ].filter((part): part is string => part !== null);
  const personal = props.personal;
  const referral = props.referral;

  return (
    <PrintLayout
      title={k('document_title', { name: props.patient.name })}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} /> : undefined}
          clinic={{ name: t('print.case_report.team'), lines: [t('print.case_report.department')] }}
          title={k('title')}
          meta={[t('print.case_report.generated', { date: props.generatedAt }), t('print.case_report.by', { name: props.generatedBy })]}
        />
      }
      footer={<FooterConfidential start={t('print.case_report.footer')} end={t('print.case_report.footer_generated', { date: props.footerGeneratedAt })} />}
    >
      <div className="mb-print-section">
        <h2 className="mb-1 text-[22px] font-bold text-foreground">{props.patient.name !== '' ? props.patient.name : dash}</h2>
        <p className="text-print-table text-muted-foreground">{patientMeta.join(' · ')}</p>
      </div>

      {props.truncated ? <PrintEmpty>{k('truncated')}</PrintEmpty> : null}

      {personal !== null ? (
        <PrintSection title={k('personal')}>
          <InfoGrid
            items={[
              { key: 'nationality', label: k('nationality'), value: or(personal.nationality) },
              { key: 'profession', label: k('profession'), value: or(personal.profession) },
              { key: 'social', label: k('social_status'), value: or(personal.maritalStatus) },
              { key: 'education', label: k('education'), value: or(personal.education) },
              { key: 'first', label: k('first_visit'), value: or(personal.firstVisit) },
              { key: 'email', label: k('email'), value: or(personal.email) },
              { key: 'dob', label: k('date_of_birth'), value: or(personal.dateOfBirth) },
              { key: 'family', label: k('family_tel'), value: or(personal.familyTel) },
              { key: 'mother', label: k('mother'), value: or(personal.mother) },
              { key: 'father', label: k('father'), value: or(personal.father) },
              { key: 'children', label: k('children'), value: or(personal.children) },
              { key: 'address', label: k('address'), value: or(personal.address) },
              { key: 'emergency', label: k('emergency'), value: or(personal.emergencyName) },
              { key: 'relation', label: k('relation'), value: or(personal.emergencyRelation) },
              { key: 'workplace', label: k('workplace'), value: or(personal.workplace) },
              { key: 'workPhone', label: k('work_phone'), value: or(personal.workPhone) },
              { key: 'insurance', label: k('insurance_provider'), value: or(personal.insuranceProvider) },
              { key: 'holder', label: k('policy_holder'), value: or(personal.insuranceHolder) },
              { key: 'insurancePhone', label: k('insurance_phone'), value: or(personal.insurancePhone) },
              { key: 'blood', label: k('blood_type_label'), value: or(personal.bloodType) },
            ]}
          />
        </PrintSection>
      ) : null}

      {referral !== null ? (
        <PrintSection title={k('referral')}>
          {referral.diagnosis !== null ? <Field label={k('referral_diagnosis')}>{referral.diagnosis}</Field> : null}
          {referral.familyHistory !== null ? <Field label={k('family_history')}>{referral.familyHistory}</Field> : null}
          {referral.referredBy !== null || referral.referredDate !== null || referral.complaint !== null || referral.medicalHistory !== null || referral.healthStatus !== null ? (
            <Field label={k('referral_source')}>
              {referral.referredBy !== null || referral.referredDate !== null ? (
                <Field label={k('referral_label')}>
                  <span>{referral.referredBy !== null ? t('print.export_case_report.referred_by', { name: referral.referredBy }) : dash}</span>
                  {referral.referredDate !== null ? <span>{t('print.export_case_report.referral_date', { date: referral.referredDate })}</span> : null}
                </Field>
              ) : null}
              {referral.complaint !== null ? <Field label={k('chief_complaint')}>{referral.complaint}</Field> : null}
              {referral.medicalHistory !== null ? <Field label={k('medical_history_field')}>{referral.medicalHistory}</Field> : null}
              {referral.healthStatus !== null ? <Field label={k('health_status')}>{referral.healthStatus}</Field> : null}
            </Field>
          ) : null}
        </PrintSection>
      ) : null}

      {props.medications !== null ? (
        <PrintSection title={k('medications')}>
          <PrintTable
            columns={[
              { key: 'name', header: k('medicine') },
              { key: 'dosage', header: k('dosage') },
              { key: 'frequency', header: k('frequency') },
              { key: 'start', header: k('start_date') },
              { key: 'end', header: k('end_date') },
            ]}
            rows={props.medications.map((row) => ({ name: or(row.name), dosage: or(row.dosage), frequency: or(row.frequency), start: or(row.start), end: row.end ?? t('print.case_report.ongoing') }))}
            empty={k('no_medications')}
          />
        </PrintSection>
      ) : null}

      {props.medicalHistory !== null ? (
        <PrintSection title={k('medical_history')}>
          <PrintTable
            columns={[
              { key: 'type', header: k('type') },
              { key: 'name', header: k('name') },
              { key: 'since', header: k('since') },
              { key: 'notes', header: t('print.case_report.notes') },
            ]}
            rows={props.medicalHistory.map((row) => ({ type: row.type !== null ? k(row.type) : dash, name: or(row.name), since: or(row.since), notes: or(row.notes) }))}
            empty={k('no_medical_history')}
          />
        </PrintSection>
      ) : null}

      {props.surgicalHistory !== null ? (
        <PrintSection title={k('surgical_history')}>
          <PrintTable
            columns={[
              { key: 'name', header: k('procedure') },
              { key: 'date', header: t('print.case_report.date') },
              { key: 'hospital', header: k('hospital') },
              { key: 'surgeon', header: k('surgeon') },
              { key: 'notes', header: t('print.case_report.notes') },
            ]}
            rows={props.surgicalHistory.map((row) => ({ name: or(row.name), date: or(row.date), hospital: or(row.hospital), surgeon: or(row.surgeon), notes: or(row.notes) }))}
            empty={k('no_surgical_history')}
          />
        </PrintSection>
      ) : null}

      {props.rehabilitation !== null ? (
        <PrintSection title={k('rehabilitation')}>
          <PrintTable
            columns={[
              { key: 'condition', header: k('rehab_condition') },
              { key: 'treatment', header: k('treatment') },
              { key: 'duration', header: t('print.case_report.duration') },
              { key: 'clinic', header: k('clinic') },
              { key: 'notes', header: t('print.case_report.notes') },
            ]}
            rows={props.rehabilitation.map((row) => ({ condition: or(row.condition), treatment: or(row.treatment), duration: or(row.duration), clinic: or(row.clinic), notes: or(row.notes) }))}
            empty={k('no_rehabilitation')}
          />
        </PrintSection>
      ) : null}

      {props.cases !== null ? (
        <PrintSection title={k('cases')}>
          {props.cases.length === 0 ? <PrintEmpty>{k('no_cases')}</PrintEmpty> : null}
          {props.cases.map((kase, caseIndex) => (
            <div key={caseIndex} className="mb-3 rounded-sm border border-border p-2.5">
              <div className="mb-1.5 flex items-start justify-between gap-4">
                <span className="font-bold">{kase.title ?? t('print.case_report.case')}</span>
                <PrintBadge tone={kase.statusTone}>{kase.status}</PrintBadge>
              </div>
              <div className="mb-2 text-print-label text-muted-foreground">
                {[kase.bodyArea, kase.severity, t('print.export_case_report.started', { date: or(kase.start) }), kase.closed !== null ? t('print.export_case_report.closed', { date: kase.closed }) : null]
                  .filter((part): part is string => part !== null)
                  .join(' · ')}
              </div>
              <div className="grid grid-cols-2 gap-x-3">
                <Field label={t('print.export_case_report.injury_type')}>{or(kase.type)}</Field>
                <Field label={t('print.case_report.cause')}>{or(kase.cause)}</Field>
              </div>
              {kase.diagnosis !== null ? <Field label={t('print.case_report.diagnosis')}>{kase.diagnosis}</Field> : null}
              {kase.activities.personal !== null || kase.activities.work !== null || kase.activities.devices !== null ? (
                <Field label={t('print.case_report.activities')}>
                  {kase.activities.personal !== null ? <Field label={k('activities_personal')}>{kase.activities.personal}</Field> : null}
                  {kase.activities.work !== null ? <Field label={k('activities_work')}>{kase.activities.work}</Field> : null}
                  {kase.activities.devices !== null ? <Field label={k('activities_devices')}>{kase.activities.devices}</Field> : null}
                </Field>
              ) : null}
              {kase.notes !== null ? <Field label={t('print.export_case_report.case_notes')}>{kase.notes}</Field> : null}

              <SubTitle>{t('print.case_report.sessions')}</SubTitle>
              {kase.sessions.length > 0 ? (
                <>
                  <PrintTable
                    columns={[
                      { key: 'number', header: t('print.case_report.number') },
                      { key: 'date', header: t('print.case_report.date') },
                      { key: 'duration', header: t('print.case_report.duration') },
                      { key: 'progression', header: t('print.case_report.progression') },
                      { key: 'notes', header: t('print.case_report.notes') },
                    ]}
                    rows={kase.sessions.map((session, index) => ({
                      number: String(index + 1),
                      date: or(session.date),
                      duration: session.durationMinutes !== null ? t('print.common.minutes', { count: session.durationMinutes }) : dash,
                      progression: or(session.progression),
                      notes: or(session.notes),
                    }))}
                  />
                  {kase.sessions.map((session, index) =>
                    session.exercises.length > 0 ? (
                      <Fragment key={index}>
                        <SubTitle>{t('print.export_case_report.session_exercises', { number: index + 1, date: or(session.date) })}</SubTitle>
                        <PrintTable
                          columns={[
                            { key: 'name', header: t('print.export_case_report.exercise') },
                            { key: 'sets', header: t('print.export_case_report.sets') },
                            { key: 'reps', header: t('print.export_case_report.reps') },
                            { key: 'notes', header: t('print.case_report.notes') },
                          ]}
                          rows={session.exercises.map((row) => ({ name: or(row.name), sets: or(row.sets), reps: or(row.reps), notes: or(row.notes) }))}
                        />
                      </Fragment>
                    ) : null,
                  )}
                </>
              ) : (
                <PrintEmpty>{k('no_sessions')}</PrintEmpty>
              )}

              {kase.physical !== null ? (
                <>
                  <SubTitle>{k('physical')}</SubTitle>
                  <PrintDescriptionList
                    items={[
                      { key: 'pain', label: t('print.export_case_report.pain_level'), value: or(kase.physical.painLevel) },
                      { key: 'inspection', label: t('print.export_case_report.inspection'), value: or(kase.physical.inspection) },
                      { key: 'palpation', label: t('print.export_case_report.palpation'), value: or(kase.physical.palpation) },
                      { key: 'rom', label: k('rom'), value: kase.physical.romRecorded ? k('rom_recorded') : dash },
                      { key: 'medications', label: k('medications_problem'), value: or(kase.physical.medications) },
                      { key: 'limits', label: t('print.export_case_report.functional_limits'), value: or(kase.physical.functionalLimits) },
                      { key: 'sensory', label: k('sensory'), value: or(kase.physical.sensory) },
                      { key: 'gait', label: k('ergo_gait'), value: or(kase.physical.ergoGait) },
                    ]}
                  />
                </>
              ) : null}

              {kase.lifestyle.length > 0 ? (
                <>
                  <SubTitle>{k('lifestyle')}</SubTitle>
                  <PrintTable
                    columns={[
                      { key: 'activity', header: t('print.export_case_report.activity') },
                      { key: 'work', header: t('print.export_case_report.work') },
                      { key: 'sleep', header: t('print.export_case_report.sleep') },
                      { key: 'diet', header: t('print.export_case_report.diet') },
                      { key: 'smoking', header: t('print.export_case_report.smoking') },
                      { key: 'alcohol', header: t('print.export_case_report.alcohol') },
                      { key: 'notes', header: t('print.case_report.notes') },
                    ]}
                    rows={kase.lifestyle.map((row) => ({ activity: or(row.activity), work: or(row.work), sleep: or(row.sleep), diet: or(row.diet), smoking: or(row.smoking), alcohol: or(row.alcohol), notes: or(row.notes) }))}
                  />
                </>
              ) : null}

              {kase.psychological.length > 0 ? (
                <>
                  <SubTitle>{k('psychological')}</SubTitle>
                  <PrintTable
                    columns={[
                      { key: 'stress', header: t('print.export_case_report.stress') },
                      { key: 'motivation', header: t('print.export_case_report.motivation') },
                      { key: 'barriers', header: t('print.export_case_report.barriers') },
                      { key: 'compliance', header: t('print.export_case_report.compliance') },
                      { key: 'notes', header: t('print.case_report.notes') },
                    ]}
                    rows={kase.psychological.map((row) => ({ stress: or(row.stress), motivation: or(row.motivation), barriers: or(row.barriers), compliance: or(row.compliance), notes: or(row.notes) }))}
                  />
                </>
              ) : null}

              {kase.documents.length > 0 ? (
                <>
                  <SubTitle>{k('documents')}</SubTitle>
                  <PrintTable
                    columns={[
                      { key: 'name', header: k('file_name') },
                      { key: 'category', header: k('category') },
                      { key: 'type', header: k('file_type') },
                    ]}
                    rows={kase.documents.map((doc) => ({ name: or(doc.fileName), category: or(doc.category), type: or(doc.fileType) }))}
                  />
                </>
              ) : null}
            </div>
          ))}
        </PrintSection>
      ) : null}

      {props.notes !== null ? (
        <PrintSection title={k('notes_section')}>
          {props.notes.profile !== null ? (
            <div className="mb-2 border-b border-muted pb-2">
              <div className="mb-0.5 text-print-label text-muted-foreground">{k('profile_note', { date: props.notes.profile.date })}</div>
              <div className="whitespace-pre-line">{props.notes.profile.text}</div>
            </div>
          ) : null}
          {props.notes.forms.map((form, index) => (
            <div key={index} className="mb-2 border-b border-muted pb-2">
              <div className="mb-0.5 text-print-label text-muted-foreground">
                {[
                  form.template ?? k('assessment_form'),
                  or(form.filledAt),
                  form.case !== null ? k('note_case', { title: form.case }) : null,
                  form.session !== null ? k('note_session', { date: form.session }) : null,
                ]
                  .filter((part): part is string => part !== null)
                  .join(' · ')}
              </div>
              {form.answers.length > 0 ? (
                <table className="mt-1.5 w-full border-collapse text-print-table">
                  <tbody>
                    {form.answers.map((answer, answerIndex) => (
                      <tr key={answerIndex}>
                        <td className="w-[35%] py-1 pe-2 align-top text-print-label text-muted-foreground">{answer.label ?? k('field')}</td>
                        <td className="py-1">{answer.value}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              ) : (
                <div className="text-muted-foreground">{k('no_answers')}</div>
              )}
            </div>
          ))}
          {props.notes.profile === null && props.notes.forms.length === 0 ? <PrintEmpty>{k('no_notes')}</PrintEmpty> : null}
        </PrintSection>
      ) : null}
    </PrintLayout>
  );
}
