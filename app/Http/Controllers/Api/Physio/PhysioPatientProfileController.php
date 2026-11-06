<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Spa\DocumentFileUsageGuard;
use App\Core\Support\EncryptedId;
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
use App\Domains\Injuries\Presenters\PatientGlobalDocumentTreePresenter;
use App\Domains\Injuries\Requests\StoreCaseRules;
use App\Domains\Injuries\Requests\UpdateCaseRules;
use App\Domains\Injuries\Services\InjuryDocumentService;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\PatientPortal\Models\AccountActivationToken;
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
use App\Domains\Patients\Requests\PatientGlobalDocumentUploadRules;
use App\Domains\Patients\Requests\UnlinkPatientRules;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Models\FileUsage;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\PatientProfile\PatientDocumentGroupResource;
use App\Http\Resources\Physio\PatientProfile\PatientProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio patient profile (F8): header, cases, reminders, activation, unlink, and global files.
 * Case fields stay caseForm.* so a 422 matches the React modals.
 */
final class PhysioPatientProfileController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioRecords $records,
        private readonly InjuryService $injuries,
        private readonly PatientPortalService $portal,
        private readonly SetPatientAppointmentRemindersAction $reminders,
        private readonly UnlinkPatientFromTherapistAction $unlink,
        private readonly CreateCaseAction $createCase,
        private readonly PatientGlobalDocumentTreePresenter $documents,
        private readonly PatientDocumentService $patientDocuments,
        private readonly InjuryDocumentService $caseDocuments,
        private readonly UploadPatientDocumentFileAction $uploadPatientDocument,
        private readonly UploadInjuryDocumentFileAction $uploadCaseDocument,
        private readonly DeletePatientDocumentAction $deletePatientDocument,
        private readonly DeleteInjuryDocumentAction $deleteCaseDocument,
    ) {}

    public function show(string $patient): JsonResponse
    {
        $record = $this->records->patient($patient);

        return (new PatientProfileResource(
            $record,
            cases: $this->injuries->listForPatientProfile((int) $record->user_id, (int) auth()->id()),
            nextAppointment: $this->patients->nextUpcomingAppointment($record),
            healthRecords: $this->patients->healthProfileRecordCount($record),
            canRemove: $this->patients->canUnlinkFromTherapist((int) $record->id),
            activation: $this->portal->physioActivationFlags($record),
        ))->response();
    }

    public function updateReminders(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        $enabled = $request->boolean('enabled');

        try {
            $this->reminders->execute(new SetPatientAppointmentRemindersData(
                patientId: (int) $record->id,
                actorUserId: (int) auth()->id(),
                enabled: $enabled,
            ));
        } catch (PatientRemindersTurnedOffByPatientException $exception) {
            throw ValidationException::withMessages(['enabled' => $exception->getMessage()]);
        }

        $this->patients->forgetFindForTherapistMemo((int) $record->id, (int) auth()->id());

        return MutationResultResource::of([
            'message' => $enabled
                ? 'Appointment reminders are back on for upcoming appointments.'
                : 'Appointment reminders are off. Scheduled reminders were cancelled.',
        ]);
    }

    /**
     * A refusal lists every reason under `errors.reasons`.
     */
    public function destroy(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient);
        Gate::authorize('unlink', $record);
        $request->validate(UnlinkPatientRules::rules(), UnlinkPatientRules::messages());

        try {
            $this->unlink->execute((int) $record->id, (int) auth()->id());
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException $exception) {
            $reasons = $exception instanceof PatientHasClinicalDataException
                ? ($exception->counts?->toReasonItems() ?? [])
                : ['They have an active portal account'];

            throw ValidationException::withMessages(['reasons' => $reasons !== [] ? $reasons : [$exception->getMessage()]]);
        }

        return MutationResultResource::of(['message' => 'Patient removed from your list.']);
    }

    public function sendActivation(string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        Gate::authorize('create', AccountActivationToken::class);

        if ($this->portal->activationTargetHasClaimedAccount((int) $record->id)) {
            throw ValidationException::withMessages(['activation' => 'This patient has already logged in.']);
        }

        $phone = trim($this->portal->activationContext((int) $record->id)->phone);
        if ($phone === '') {
            throw ValidationException::withMessages(['activation' => 'Add a phone number before sending an activation link.']);
        }

        try {
            $sent = $this->portal->sendActivationLink((int) $record->id, $phone, (int) auth()->id());
        } catch (ActivationRateLimitException $exception) {
            $title = $exception->isSenderLimit()
                ? 'Activation send limit reached'
                : 'Patient activation limit reached';

            throw ValidationException::withMessages(['activation' => [$title, $exception->getMessage()]]);
        }

        if (! $sent) {
            throw ValidationException::withMessages(['activation' => 'This patient has already logged in.']);
        }

        return MutationResultResource::of([
            'message' => 'Activation link sent',
            'detail' => 'The patient will receive a WhatsApp message with a link to set their password.',
        ]);
    }

    public function storeCase(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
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

        return MutationResultResource::of([
            'id' => EncryptedId::encode((int) $case->id),
            'message' => 'Case created',
        ], 201);
    }

    public function updateCase(Request $request, string $patient, string $case): JsonResponse
    {
        $injury = $this->records->case($patient, $case, 'update');

        if (CaseMutationGuard::isClosed($injury)) {
            throw ValidationException::withMessages(['case' => 'This case is closed. Reopen the case to make changes.']);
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

        return MutationResultResource::of(['message' => 'Case updated']);
    }

    public function documents(string $patient): JsonResponse
    {
        $record = $this->records->patient($patient);

        return PatientDocumentGroupResource::collection(
            $this->documents->forPatient((int) $record->user_id, (int) auth()->id()),
        )->response();
    }

    public function storeDocument(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        Gate::authorize('create', FileUsage::class);
        $profile = $request->user()?->therapistProfile;
        abort_if($profile === null, 403);

        $validated = $request->validate(PatientGlobalDocumentUploadRules::rules(), PatientGlobalDocumentUploadRules::messages());
        $group = (string) $validated['group'];
        $case = $group === 'general' ? null : $this->records->case($patient, $group, 'update');
        $saved = 0;

        try {
            if ($case !== null) {
                CaseMutationGuard::assertOpen($case, 'Cannot modify documents on a closed case.');
            }
            foreach ($request->file('files', []) as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                if ($case === null) {
                    $this->uploadPatientDocument->execute(
                        file: $file,
                        therapistProfileId: (int) $profile->id,
                        patientId: (int) $record->id,
                        category: '',
                        uploadedBy: (int) auth()->id(),
                    );
                } else {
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
            throw ValidationException::withMessages(['files' => $exception->getMessage()]);
        }

        $label = $case === null ? 'General' : 'the case';

        return MutationResultResource::of([
            'saved' => $saved,
            'message' => $saved === 1 ? '1 file added to '.$label : $saved.' files added to '.$label,
        ]);
    }

    public function documentUrl(string $patient, string $kind, string $document): JsonResponse
    {
        $record = $this->records->patient($patient);
        $id = EncryptedId::decode($document);

        if ($kind === 'general') {
            $file = $this->ownedGeneral($record, $id);
            abort_if($file === null, 404);

            return MutationResultResource::of(['url' => $this->patientDocuments->temporaryDownloadUrl($file)]);
        }

        $file = $this->ownedCaseDocument($record, $id);
        abort_if($file === null, 404);

        return MutationResultResource::of(['url' => $this->caseDocuments->temporaryDownloadUrl($id)]);
    }

    public function destroyDocument(string $patient, string $kind, string $document): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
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

            return MutationResultResource::deleted();
        }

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
            throw ValidationException::withMessages(['document' => $exception->getMessage()]);
        }
        DocumentFileUsageGuard::authorizeDeleteIfPresent(
            (string) $file->file_path,
            static fn (string $ability, mixed $model): mixed => Gate::authorize($ability, $model),
        );
        $this->deleteCaseDocument->execute($id, (int) $profile->id);

        return MutationResultResource::deleted();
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
