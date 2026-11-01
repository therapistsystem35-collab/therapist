<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Templates\TemplateManagementHold;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Physio template library (F6). List and the one contextual action
 * (activate, deactivate, hide, restore, or delete) use TemplateService.
 */
final class PhysioTemplateController
{
    public function index(Request $request, TemplateService $templates): JsonResponse
    {
        $user = $this->therapist($request);
        $this->assertManagementOpen();
        Gate::authorize('viewAny', Template::class);

        $rows = $templates->listVisibleToTherapist((int) $user->id);
        $flags = $templates->templateRowFlags((int) $user->id, $rows);

        return response()->json([
            'data' => $rows->map(fn (Template $template): array => $this->card($template, $flags[(int) $template->id] ?? [
                'isActive' => false,
                'canHardDelete' => false,
            ], $templates, (int) $user->id))->values()->all(),
        ]);
    }

    public function action(Request $request, string $template, TemplateService $templates): JsonResponse
    {
        $user = $this->therapist($request);
        $this->assertManagementOpen();

        $record = $templates->findVisibleToTherapist(EncryptedId::decode($template), (int) $user->id);
        abort_if($record === null, 404);

        $flags = $templates->templateRowFlags(
            (int) $user->id,
            new Collection([$record]),
        );
        $row = $flags[(int) $record->id] ?? ['isActive' => false, 'canHardDelete' => false];
        $active = (bool) $row['isActive'];

        try {
            if ($record->type === TemplateType::System) {
                if ($templates->isSystemTemplateHiddenForTherapist($record, (int) $user->id)) {
                    $templates->unhideSystemTemplateForTherapist($record, (int) $user->id);
                    $message = 'Template activated.';
                } else {
                    $templates->hideSystemTemplateForTherapist($record, (int) $user->id);
                    $message = 'Template deactivated.';
                }
            } elseif (! $active) {
                Gate::authorize('update', $record);
                $templates->activateTemplate($record, (int) $user->id);
                $message = 'Template activated.';
            } elseif ((bool) $row['canHardDelete']) {
                Gate::authorize('delete', $record);
                $templates->deleteCustomTemplate($record);
                $message = 'Template deleted.';
            } else {
                Gate::authorize('update', $record);
                $templates->deactivateTemplate($record, (int) $user->id);
                $message = 'Template deactivated.';
            }
        } catch (AuthorizationException|HttpException $exception) {
            throw $exception;
        } catch (Throwable $throwable) {
            $text = trim($throwable->getMessage());

            return response()->json([
                'message' => $text !== '' ? $text : 'Template action could not be completed.',
            ], 422);
        }

        return response()->json(['data' => ['message' => $message]]);
    }

    /**
     * @param  array{isActive: bool, canHardDelete: bool}  $flags
     * @return array<string, mixed>
     */
    private function card(Template $template, array $flags, TemplateService $templates, int $therapistId): array
    {
        $isSystem = $template->type === TemplateType::System || (bool) $template->is_default;
        $active = (bool) $flags['isActive'];
        $canDelete = (bool) $flags['canHardDelete'];
        $publication = $template->status instanceof TemplatePublicationStatus
            ? $template->status
            : TemplatePublicationStatus::Published;
        $action = ! $active
            ? 'Activate'
            : ($template->type === TemplateType::System ? 'Deactivate' : ($canDelete ? 'Delete' : 'Deactivate'));

        return [
            'id' => EncryptedId::encode((int) $template->id),
            'name' => (string) $template->name,
            'description' => (string) ($template->desc ?? ''),
            'is_system' => $isSystem,
            'is_active' => $active,
            'publication' => $isSystem ? null : $publication->value,
            'publication_label' => $isSystem ? null : $publication->label(),
            'icon' => (bool) $template->applies_to_session && ! (bool) $template->applies_to_case
                ? 'chart-bar'
                : 'document-text',
            'action' => $action,
            'can_edit' => $templates->canEditCustomTemplateMetadata($template, $therapistId),
        ];
    }

    private function therapist(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
    }

    private function assertManagementOpen(): void
    {
        abort_if(TemplateManagementHold::active(), 403, 'Template management is temporarily unavailable.');
    }
}
