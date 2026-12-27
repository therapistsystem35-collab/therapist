<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Actions\BlockBookingPhoneAction;
use App\Domains\Booking\Actions\UnblockBookingPhoneAction;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Requests\BlockedNumberRules;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Http\Data\Admin\BlockedNumbers\BlockedNumbersData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin "Blocked numbers": the only place a number is blocked from or returned to online booking.
 * Behind EnsureUserIsAdmin with the rest of the admin API.
 *
 * GET    /api/admin/blocked-numbers           {numbers, therapists}
 * POST   /api/admin/blocked-numbers           {phone, therapist_id?, reason}
 * DELETE /api/admin/blocked-numbers/{number}
 */
final class AdminBookingBlockedNumbersController
{
    public function __construct(private readonly BlockedPhoneRepository $blocked) {}

    public function index(): JsonResponse
    {
        $therapists = User::query()
            ->where('role', UserRole::Therapist->value)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'role']);

        return new JsonResponse(['data' => BlockedNumbersData::forRows($this->blocked->all(), $therapists)]);
    }

    public function store(Request $request, BlockBookingPhoneAction $block): JsonResponse
    {
        $data = $request->validate(BlockedNumberRules::rules());
        $therapist = (string) ($data['therapist_id'] ?? '');

        [, $added] = $block->execute(
            $request->user(),
            (string) $data['phone'],
            $therapist === '' ? null : EncryptedId::decode($therapist),
            (string) $data['reason'],
        );

        return MutationResultResource::of(['added' => $added], $added ? 201 : 200);
    }

    public function destroy(Request $request, string $number, UnblockBookingPhoneAction $unblock): JsonResponse
    {
        return MutationResultResource::of(['removed' => $unblock->execute($request->user(), EncryptedId::decode($number))]);
    }
}
