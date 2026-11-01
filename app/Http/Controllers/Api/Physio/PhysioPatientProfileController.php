<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Requests\StoreCaseRules;
use App\Domains\Injuries\Requests\UpdateCaseRules;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientRemindersTurnedOffByPatientException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Patients\Requests\PatientDocumentRecordRules;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserAccountStatusService;
use App\Filament\Physio\Patients\Support\PatientGlobalDocumentTree;
use App\Filament\Support\DocumentFileUsageGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Physio patient profile (F8): header, cases, reminders, activation, unlink, and global files.
 * Case fields stay caseForm.* so a 422 matches the Livewire modals.
 */
final class PhysioPatientProfileController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly InjuryService $injuries,
        private readonly PatientPortalService $portal,
        private readonly AccountActivationService $activation,
        private readonly UserAccountStatusService $accountStatus,
        private readonly SetPatientAppointmentRemindersAction $reminders,
        private readonly UnlinkPatientFromTherapistAction $unlink,
        private readonly PatientRelationshipGuardRepository $relationshipGuard,
        private readonly CreateCaseAction $createCase,
        private readonly PatientGlobalDocumentTree $documents,
        private readonly PatientDocumentService $patientDocuments,
        private readonly InjuryDocumentService $caseDocuments,
        private readonly UploadPatientDocumentFileAction $uploadPatientDocument,
        private readonly UploadInjuryDocumentFileAction $uploadCaseDocument,
        private readonly DeletePatientDocumentAction $deletePatientDocument,
        private readonly DeleteInjuryDocumentAction $deleteCaseDocument,
    ) {}

    public function show(string $patient): JsonResponse
    {
        return response()->json($this->payload($this->patient($patient)));
    }

    public function updateReminders(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        $enabled = $request->boolean('enabled');

        try {
            $this->reminders->execute(new SetPatientAppointmentRemindersData(
                patientId: (int) $record->id,
                actorUserId: (int) auth()->id(),
                enabled: $enabled,
            ));
        } catch (PatientRemindersTurnedOffByPatientException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $this->patients->forgetFindForTherapistMemo((int) $record->id, (int) auth()->id());

        return response()->json([
            'data' => [
                'message' => $enabled
                    ? 'Appointment reminders are back on for upcoming appointments.'
                    : 'Appointment reminders are off. Scheduled reminders were cancelled.',
            ],
        ]);
    }

    public function destroy(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('unlink', $record);

        if ((string) $request->input('confirm') !== 'DELETE') {
            return response()->json([
                'message' => 'Type DELETE to remove this patient.',
                'errors' => ['confirm' => ['Type DELETE to remove this patient.']],
            ], 422);
        }

        try {
            $this->unlink->execute((int) $record->id, (int) auth()->id());
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException $exception) {
            $reasons = $exception instanceof PatientHasClinicalDataException
                ? ($exception->counts?->toReasonItems() ?? [])
                : ['They have an active portal account'];

            return response()->json([
                'message' => $exception->getMessage(),
                'reasons' => $reasons !== [] ? $reasons : [$exception->getMessage()],
            ], 422);
        }

        return response()->json(['data' => ['message' => 'Patient removed from your list.']]);
    }

    public function sendActivation(string $patient): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        Gate::authorize('create', AccountActivationToken::class);

        if ($this->portal->activationTargetHasClaimedAccount((int) $record->id)) {
            return response()->json(['message' => 'This patient has already logged in.'], 422);
        }

        $context = $this->portal->activationContext((int) $record->id);
        $phone = trim($context->phone);
        if ($phone === '') {
            return response()->json(['message' => 'Add a phone number before sending an activation link.'], 422);
        }

        try {
            $sent = $this->portal->sendActivationLink((int) $record->id, $phone, (int) auth()->id());
        } catch (ActivationRateLimitException $exception) {
            $title = $exception->isSenderLimit()
                ? 'Activation send limit reached'
                : 'Patient activation limit reached';

            return response()->json(['message' => $title, 'detail' => $exception->getMessage()], 422);
        }

        if (! $sent) {
            return response()->json(['message' => 'This patient has already logged in.'], 422);
        }

        return response()->json([
            'data' => [
                'message' => 'Activation link sent',
                'detail' => 'The patient will receive a WhatsApp message with a link to set their password.',
            ],
        ]);
    }

    public function storeCase(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        Gate::authorize('create', Injury::class);
        $this->normalizeCaseForm($request, creating: true);
        $request->validate(StoreCaseRules::rules());
        $form = (array) $request->input('caseForm', []);

        $case = $this->createCase->execute(new CreateCaseData(
            patientUserId: (int) $record->user_id,
            therapistUserId: (int) auth()->id(),
            title: trim((string) ($form['title'] ?? '')),
            diagnose: $this->blank($form['diagnose'] ?? null),
            injuryType: $this->blank($form['injury_type'] ?? null),
            bodyArea: $this->blank($form['body_area'] ?? null),
            severity: $this->blank($form['severity'] ?? null),
            cause: $this->blank($form['cause'] ?? null),
            injuryDate: $this->blank($form['injury_date'] ?? null),
            notes: $this->blank($form['notes'] ?? null),
            status: 'active',
        ));

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $case->id),
                'message' => 'Case created',
            ],
        ], 201);
    }

    public function updateCase(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        $injury = $this->ownedCase($case, $record);
        Gate::authorize('update', $injury);

        if (CaseMutationGuard::isClosed($injury)) {
            return response()->json(['message' => 'This case is closed. Reopen the case to make changes.'], 422);
        }

        $this->normalizeCaseForm($request, creating: false);
        $request->validate(UpdateCaseRules::rules());
        $form = (array) $request->input('caseForm', []);
        $status = (string) ($form['status'] ?? 'active');

        $this->injuries->updateCase($injury, new UpdateCaseData(
            title: trim((string) ($form['title'] ?? '')),
            diagnose: $this->blank($form['diagnose'] ?? null),
            injuryType: $this->blank($form['injury_type'] ?? null),
            bodyArea: $this->blank($form['body_area'] ?? null),
            severity: $this->blank($form['severity'] ?? null),
            cause: $this->blank($form['cause'] ?? null),
            injuryDate: $this->blank($form['injury_date'] ?? null),
            notes: $this->blank($form['notes'] ?? null),
            status: $status,
            endDate: $status === 'closed' ? $this->blank($form['end_date'] ?? null) : null,
            dischargeSummary: $this->blank($form['discharge_summary'] ?? null),
        ));

        return response()->json(['data' => ['message' => 'Case updated']]);
    }

    public function documents(string $patient): JsonResponse
    {
        $record = $this->patient($patient);

        return response()->json(['data' => $this->documentGroups($record)]);
    }

    public function storeDocument(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        Gate::authorize('create', FileUsage::class);
        $profile = $request->user()?->therapistProfile;
        abort_if($profile === null, 403);

        $validated = $request->validate([
            'group' => ['required', 'string'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'mimes:'.PatientDocumentRecordRules::ALLOWED_MIMES, 'max:'.PatientDocumentRecordRules::MAX_FILE_SIZE_KB],
        ], [
            'group.required' => 'Pick a group, then add files.',
            'files.required' => 'Please choose a file to upload.',
            'files.*.mimes' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
            'files.*.max' => 'File size may not exceed 20MB.',
        ]);

        $group = (string) $validated['group'];
        $saved = 0;

        try {
            foreach ($request->file('files', []) as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                if ($group === 'general') {
                    $this->uploadPatientDocument->execute(
                        file: $file,
                        therapistProfileId: (int) $profile->id,
                        patientId: (int) $record->id,
                        category: '',
                        uploadedBy: (int) auth()->id(),
                    );
                } else {
                    $case = $this->ownedCase($group, $record);
                    Gate::authorize('update', $case);
                    CaseMutationGuard::assertOpen($case, 'Cannot modify documents on a closed case.');
                    $this->uploadCaseDocument->execute(new UploadInjuryDocumentFileData(
                        injuryId: (int) $case->id,
                        uploadedBy: (int) auth()->id(),
                        file: $file,
                        category: null,
                    ));
                }
                $saved++;
            }
        } catch (InvalidCaseStateException|StorageQuotaExceededException|UploadRateLimitException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $label = $group === 'general' ? 'General' : 'the case';

        return response()->json([
            'data' => [
                'message' => $saved === 1 ? '1 file added to '.$label : $saved.' files added to '.$label,
                'groups' => $this->documentGroups($record),
            ],
        ]);
    }

    public function documentUrl(string $patient, string $kind, string $document): JsonResponse
    {
        $record = $this->patient($patient);
        $id = EncryptedId::decode($document);

        if ($kind === 'general') {
            $file = $this->ownedGeneral($record, $id);
            abort_if($file === null, 404);

            return response()->json(['data' => ['url' => $this->patientDocuments->temporaryDownloadUrl($file)]]);
        }

        $file = $this->ownedCaseDocument($record, $id);
        abort_if($file === null, 404);

        return response()->json(['data' => ['url' => $this->caseDocuments->temporaryDownloadUrl($id)]]);
    }

    public function destroyDocument(string $patient, string $kind, string $document): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        $profile = auth()->user()?->therapistProfile;
        abort_if($profile === null, 403);
        $id = EncryptedId::decode($document);

        if ($kind === 'general') {
            $file = $this->ownedGeneral($record, $id);
            abort_if($file === null, 404);
            DocumentFileUsageGuard::authorizeDeleteIfPresent(
                (string) $file->file_path,
                static fn (string $ability, mixed $model): mixed => Gate::authorize($ability, $model),
            );
            $this->deletePatientDocument->execute($id, (int) $profile->id);
        } else {
            $file = $this->ownedCaseDocument($record, $id);
            abort_if($file === null, 404);
            $case = $this->injuries->findCaseSummaryForTherapist(
                (int) $file->injury_id,
                (int) $record->user_id,
                (int) auth()->id(),
            );
            abort_if($case === null, 403);
            Gate::authorize('update', $case);
            try {
                CaseMutationGuard::assertOpen($case, 'Cannot modify documents on a closed case.');
            } catch (InvalidCaseStateException $exception) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }
            DocumentFileUsageGuard::authorizeDeleteIfPresent(
                (string) $file->file_path,
                static fn (string $ability, mixed $model): mixed => Gate::authorize($ability, $model),
            );
            $this->deleteCaseDocument->execute($id, (int) $profile->id);
        }

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Patient $patient): array
    {
        $patient->loadMissing(['user', 'appointments']);
        $account = $patient->user;
        $age = (int) ($patient->age ?? 0);
        $gender = match ($account?->gender) {
            'male' => 'Male',
            'female' => 'Female',
            default => null,
        };
        $next = $patient->appointments()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereDate('date', '>=', now()->toDateString())
            ->orderBy('date')
            ->orderBy('time')
            ->first();
        $cases = $this->cases($patient);
        $active = collect($cases)->where('status', 'active')->count();
        $medical = $patient->medicalHistory()->count()
            + $patient->previousRehabilation()->count()
            + $patient->surgicalHistory()->count()
            + $patient->documents()->count();
        $id = EncryptedId::encode((int) $patient->id);
        $remindersOn = (bool) ($patient->appointment_reminders_enabled ?? true);
        $lockedBy = null;
        if (! $remindersOn) {
            $by = (string) $patient->appointment_reminders_disabled_by;
            $lockedBy = in_array($by, [
                SetPatientAppointmentRemindersAction::SOURCE_PATIENT,
                SetPatientAppointmentRemindersAction::SOURCE_GUARDIAN,
            ], true) ? $by : null;
        }

        $canRemove = true;
        try {
            $this->relationshipGuard->assertUnlinkAllowed((int) $patient->id);
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException) {
            $canRemove = false;
        }

        return [
            'patient_id' => $id,
            'name' => $patient->fullName(),
            'initials' => $account?->initials() ?? '',
            'file_no' => $patient->file_no,
            'reminders_enabled' => $remindersOn,
            'reminders_locked_by' => $lockedBy,
            'can_remove' => $canRemove,
            'activation' => $this->activationFlags($patient),
            'age' => $account?->date_of_birth !== null && $age > 0 ? $age.' yrs' : null,
            'gender' => $gender,
            'phone' => $account?->phone,
            'email' => filled($account?->email) ? (string) $account->email : null,
            'active_cases' => $active,
            'total_cases' => count($cases),
            'next_appointment' => $next === null ? null : [
                'date' => (string) $next->date,
                'time' => $next->time ? TherapistTimezone::formatTime($next) : null,
            ],
            'folders' => [
                [
                    'key' => 'subjective',
                    'href' => '/physio-dashboard/patients/subjective-info?patient_id='.$id,
                    'title' => 'Subjective Info',
                    'count' => 'Intake forms',
                    'filled' => true,
                    'desc' => 'Overview and dymographic',
                ],
                [
                    'key' => 'medical',
                    'href' => '/physio-dashboard/patients/medical-history?patient_id='.$id,
                    'title' => 'Health Profile',
                    'count' => $medical > 0
                        ? $medical.' '.($medical === 1 ? 'record' : 'records')
                        : 'Not filled',
                    'filled' => $medical > 0,
                    'desc' => 'Conditions, rehab, surgery, files',
                ],
            ],
            'links' => [
                'appointments' => '/physio-dashboard/patients/appointments?patient_id='.$id,
                'patients' => '/physio-dashboard/patients',
            ],
            'cases' => $cases,
            'body_areas' => CaseBodyAreas::values(),
        ];
    }

    /**
     * @return array{can_send: bool, can_resend: bool, phone: string}
     */
    private function activationFlags(Patient $patient): array
    {
        $empty = ['can_send' => false, 'can_resend' => false, 'phone' => ''];
        if ($patient->user === null || $this->portal->activationTargetHasClaimedAccount((int) $patient->id)) {
            return $empty;
        }

        $context = $this->portal->activationContext((int) $patient->id);
        $target = $this->activation->resolveActivationTargetUser($patient->user);
        $canResend = trim((string) ($target->phone ?? '')) !== ''
            && $this->accountStatus->canReceiveActivationResend($target);
        $canSend = $context->showSection
            && trim($context->phone) !== ''
            && ! $this->accountStatus->canReceiveActivationResend($target);

        return [
            'can_send' => $canSend,
            'can_resend' => $canResend,
            'phone' => $context->phone,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cases(Patient $patient): array
    {
        $cases = $this->injuries
            ->listForPatient((int) $patient->user_id, (int) auth()->id())
            ->loadMissing(['formEntries.template'])
            ->sortBy(fn (Injury $case): int => match ($case->status) {
                'active' => 0,
                'on_hold' => 1,
                'closed' => 2,
                default => 3,
            })
            ->values();
        $full = Injury::query()->whereIn('id', $cases->modelKeys())->get()->keyBy('id');

        return $cases->map(function (Injury $case) use ($patient, $full): array {
            $source = $full->get((int) $case->id) ?? $case;
            $patientId = EncryptedId::encode((int) $patient->id);
            $caseId = EncryptedId::encode((int) $case->id);

            return [
                'id' => $caseId,
                'title' => $case->title ?? '',
                'cause' => $case->cause,
                'body_area' => $case->body_area,
                'severity' => $case->severity,
                'status' => (string) ($case->status ?? 'active'),
                'injury_date' => $case->injury_date?->format('Y-m-d'),
                'end_date' => $source->end_date?->format('Y-m-d'),
                'diagnose' => $source->diagnose,
                'injury_type' => $source->injury_type,
                'notes' => $source->notes,
                'discharge_summary' => $source->discharge_summary,
                'assessment' => PhysicalExamSystemTemplates::isCompleted($case->formEntries) ? 'Done' : 'Pending',
                'closed' => CaseMutationGuard::isClosed($case),
                'href' => '/physio-dashboard/patients/case?patient_id='.$patientId.'&case_id='.$caseId,
            ];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documentGroups(Patient $patient): array
    {
        return array_map(function (array $group): array {
            $caseId = isset($group['case_id']) && $group['case_id'] !== null
                ? EncryptedId::encode((int) $group['case_id'])
                : null;

            return [
                'key' => ($group['kind'] ?? '') === 'general' ? 'general' : (string) $caseId,
                'title' => (string) ($group['title'] ?? ''),
                'open' => (bool) ($group['open'] ?? true),
                'files' => array_map(static function (array $file): array {
                    return [
                        'id' => EncryptedId::encode((int) $file['id']),
                        'kind' => (string) $file['kind'],
                        'name' => (string) $file['name'],
                        'category' => $file['category'],
                        'size' => (string) $file['size'],
                        'date' => (string) $file['date'],
                        'can_delete' => (bool) $file['can_delete'],
                    ];
                }, $group['files'] ?? []),
            ];
        }, $this->documents->forPatient((int) $patient->user_id, (int) auth()->id()));
    }

    private function patient(string $encrypted, bool $update = false): Patient
    {
        $id = EncryptedId::decode($encrypted);
        $this->guard->authorizePatientOwnership($id, (int) auth()->id());
        $patient = $this->patients->findForTherapist($id, (int) auth()->id());
        abort_if($patient === null, 404);
        $patient->loadMissing('user');
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $patient) ?? false, 403);

        return $patient;
    }

    private function ownedCase(string $encrypted, Patient $patient): Injury
    {
        $case = $this->injuries->findOwnedCaseForTherapist(
            EncryptedId::decode($encrypted),
            (int) $patient->user_id,
            (int) auth()->id(),
        );
        abort_if($case === null, 404);

        return $case;
    }

    private function ownedGeneral(Patient $patient, int $documentId): ?PatientDocument
    {
        $document = $this->patientDocuments->findById($documentId);
        if (
            ! $document instanceof PatientDocument
            || (int) $document->user_id !== (int) $patient->user_id
            || (int) $document->uploaded_by !== (int) auth()->id()
        ) {
            return null;
        }

        return $document;
    }

    private function ownedCaseDocument(Patient $patient, int $documentId): ?InjuryDocument
    {
        $document = $this->caseDocuments->findById($documentId);
        if (! $document instanceof InjuryDocument) {
            return null;
        }

        $case = $this->injuries->findCaseSummaryForTherapist(
            (int) $document->injury_id,
            (int) $patient->user_id,
            (int) auth()->id(),
        );

        return $case instanceof Injury ? $document : null;
    }

    private function normalizeCaseForm(Request $request, bool $creating): void
    {
        $form = (array) $request->input('caseForm', []);
        if (($form['severity'] ?? null) === '') {
            $form['severity'] = null;
        }
        if ($creating) {
            $form['status'] = 'active';
            $form['end_date'] = null;
        } else {
            $status = (string) ($form['status'] ?? 'active');
            if ($status !== 'closed') {
                $form['end_date'] = null;
            } elseif ($this->blank($form['end_date'] ?? null) === null) {
                $form['end_date'] = now()->format('Y-m-d');
            }
        }
        $request->merge(['caseForm' => $form]);
    }

    private function blank(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
