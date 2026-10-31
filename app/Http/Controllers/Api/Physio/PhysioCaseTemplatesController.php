<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioCaseTemplatesController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function picker(
        Request $request,
        TemplateService $templates,
    ): JsonResponse {
        Gate::authorize('viewAny', Template::class);

        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $context = (string) $request->query('context', 'case');
        abort_unless(in_array($context, ['case', 'session'], true), 404);

        $hiddenSystemIds = $templates->hiddenSystemTemplateIdSet($therapistId);
        $options = $templates->listVisibleToTherapist($therapistId)
            ->filter(static function ($template) use ($templates, $therapistId, $context, $hiddenSystemIds): bool {
                $applies = $context === 'session'
                    ? (bool) $template->applies_to_session
                    : (bool) $template->applies_to_case;

                return $applies && $templates->isActiveForTherapist($template, $therapistId, $hiddenSystemIds);
            })
            ->map(static fn ($template): array => [
                'id' => EncryptedId::encode((int) $template->id),
                'name' => (string) ($template->name ?? ''),
                'type' => is_object($template->type) ? (string) $template->type->value : (string) ($template->type ?? ''),
            ])
            ->values()
            ->all();

        return response()->json(['data' => $options]);
    }

    public function index(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        FormEntryService $entries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);

        $rows = $entries->listForCase((int) $injury->id)->loadMissing(['template']);

        return response()->json([
            'data' => $rows->map(fn (FormEntry $entry): array => $this->mapEntry($entry, $entries))->values()->all(),
            'meta' => [
                'case_status' => (string) ($injury->status ?? 'active'),
                'readonly' => (string) ($injury->status ?? 'active') === 'closed',
            ],
        ]);
    }

    public function store(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        PhysioCaseSessionGuard $guard,
        FormEntryService $entries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate([
            'template_id' => ['required', 'string'],
        ]);
        $templateId = SpaEncryptedId::decodeOrAbort((string) $validated['template_id']);

        try {
            $entry = $entries->assignToCase(new AssignTemplateToCaseData(
                templateId: $templateId,
                injuryId: (int) $injury->id,
                therapistUserId: $therapistId,
            ));
        } catch (TemplateCannotBeAssignedException $exception) {
            throw ValidationException::withMessages([
                'template_id' => [$exception->getMessage()],
            ]);
        }

        $entry->loadMissing(['template']);

        return response()->json(['data' => $this->mapEntry($entry, $entries)], 201);
    }

    public function destroy(
        Request $request,
        string $patient,
        string $case,
        string $entry,
        PatientService $patients,
        InjuryService $injuries,
        PhysioCaseSessionGuard $guard,
        FormEntryService $entries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);
        $this->assertCaseOpenForSpa($guard, $injury);

        $entryId = SpaEncryptedId::decodeOrAbort($entry);
        $owned = $entries->findOwnedActiveAssignmentForContext(
            $entryId,
            $therapistId,
            'case',
            (int) $injury->id,
        );
        abort_if($owned === null, 404);

        try {
            $entries->deleteResponse($entryId, $therapistId);
        } catch (FormEntryAnswerCannotBeSavedException $exception) {
            throw ValidationException::withMessages([
                'entry' => [$exception->getMessage()],
            ]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEntry(FormEntry $entry, FormEntryService $entries): array
    {
        return [
            'id' => EncryptedId::encode((int) $entry->id),
            'template_id' => EncryptedId::encode((int) $entry->template_id),
            'name' => $entries->entryDisplayName($entry),
            'status' => $entries->entryStatusLabel($entry),
            'status_label' => $entries->entryStatusLabel($entry),
            'filled_at' => $entry->filled_at?->toIso8601String(),
            'assigned_at' => $entry->assigned_at?->toIso8601String(),
            'is_active' => (bool) ($entry->is_active ?? true),
        ];
    }
}
