<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Templates\PhysioTemplateCardResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Physio template library (F6). List and the one contextual action
 * (activate, deactivate, hide, restore, or delete) use TemplateService.
 * The action answers `{data: {message}}`; a refused one is a 422 on `template` with the reason.
 */
final class PhysioTemplateController
{
    private const NO_FLAGS = ['isActive' => false, 'canHardDelete' => false];

    public function index(Request $request, TemplateService $templates): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('viewAny', Template::class);

        $rows = $templates->listVisibleToTherapist((int) $user->id);
        $flags = $templates->templateRowFlags((int) $user->id, $rows);

        return PhysioTemplateCardResource::collection($rows->map(static fn (Template $template): PhysioTemplateCardResource => new PhysioTemplateCardResource(
            $template,
            $flags[(int) $template->id] ?? self::NO_FLAGS,
            $templates->canEditCustomTemplateMetadata($template, (int) $user->id),
        ))->values())->response();
    }

    public function action(Request $request, string $template, TemplateService $templates): JsonResponse
    {
        $user = PhysioRecords::therapist();

        $record = $templates->findVisibleToTherapist(EncryptedId::decode($template), (int) $user->id);
        abort_if($record === null, 404);

        $flags = $templates->templateRowFlags(
            (int) $user->id,
            new Collection([$record]),
        );
        $row = $flags[(int) $record->id] ?? self::NO_FLAGS;
        $active = (bool) $row['isActive'];

        try {
            if ($record->type === TemplateType::System) {
                if ($templates->isSystemTemplateHiddenForTherapist($record, (int) $user->id)) {
                    $templates->unhideSystemTemplateForTherapist($record, (int) $user->id);
                } else {
                    $templates->hideSystemTemplateForTherapist($record, (int) $user->id);
                }
            } elseif (! $active) {
                Gate::authorize('update', $record);
                $templates->activateTemplate($record, (int) $user->id);
            } elseif ((bool) $row['canHardDelete']) {
                Gate::authorize('delete', $record);
                $templates->deleteCustomTemplate($record);
            } else {
                Gate::authorize('update', $record);
                $templates->deactivateTemplate($record, (int) $user->id);
            }
        } catch (AuthorizationException|HttpException $exception) {
            throw $exception;
        } catch (Throwable $throwable) {
            $text = trim($throwable->getMessage());
            throw ValidationException::withMessages(['template' => $text !== '' ? $text : 'Template action could not be completed.']);
        }

        return MutationResultResource::updated();
    }
}
