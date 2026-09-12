<?php

declare(strict_types=1);

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Policies\TemplatePolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function makeTemplateUser(int $id, UserRole $role): User
{
    $user = new User;
    $user->forceFill([
        'id' => $id,
        'role' => $role,
    ]);

    if ($role === UserRole::Therapist) {
        $user->setRelation('therapistProfile', new TherapistProfile([
            'user_id' => $id,
            'type' => TherapistType::PhysicalTherapist,
        ]));
    }

    return $user;
}

function makeTemplate(int $id, ?int $userId, TemplateType $type, bool $isDefault = false, bool $isActive = true): Template
{
    $template = new Template;
    $template->forceFill([
        'id' => $id,
        'user_id' => $userId,
        'type' => $type,
        'is_default' => $isDefault,
        'is_active' => $isActive,
    ]);

    return $template;
}

it('allows admin full access on TemplatePolicy', function (): void {
    $admin = makeTemplateUser(1, UserRole::Admin);
    $systemTemplate = makeTemplate(10, 1, TemplateType::System, true, true);
    $customTemplate = makeTemplate(11, 20, TemplateType::Custom, false, true);
    $policy = new TemplatePolicy;

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue()
        ->and($policy->view($admin, $systemTemplate))->toBeTrue()
        ->and($policy->view($admin, $customTemplate))->toBeTrue()
        ->and($policy->update($admin, $systemTemplate))->toBeTrue()
        ->and($policy->update($admin, $customTemplate))->toBeTrue()
        ->and($policy->delete($admin, $systemTemplate))->toBeTrue()
        ->and($policy->delete($admin, $customTemplate))->toBeTrue();
});

it('allows physio to view active system templates and create/update/delete own custom templates', function (): void {
    $physio = makeTemplateUser(20, UserRole::Therapist);
    $otherPhysio = makeTemplateUser(21, UserRole::Therapist);

    $activeSystem = makeTemplate(10, null, TemplateType::System, true, true);
    $inactiveSystem = makeTemplate(11, null, TemplateType::System, true, false);
    $ownCustom = makeTemplate(20, 20, TemplateType::Custom, false, true);
    $otherCustom = makeTemplate(21, 21, TemplateType::Custom, false, true);

    $policy = new TemplatePolicy;

    expect($policy->viewAny($physio))->toBeTrue()
        ->and($policy->create($physio))->toBeTrue()
        // Active system is visible, inactive is not
        ->and($policy->view($physio, $activeSystem))->toBeTrue()
        ->and($policy->view($physio, $inactiveSystem))->toBeFalse()
        // System cannot be updated or deleted by physio
        ->and($policy->update($physio, $activeSystem))->toBeFalse()
        ->and($policy->delete($physio, $activeSystem))->toBeFalse()
        // Own custom template
        ->and($policy->view($physio, $ownCustom))->toBeTrue()
        ->and($policy->update($physio, $ownCustom))->toBeTrue()
        ->and($policy->delete($physio, $ownCustom))->toBeTrue()
        // Other physio custom template
        ->and($policy->view($physio, $otherCustom))->toBeFalse()
        ->and($policy->update($physio, $otherCustom))->toBeFalse()
        ->and($policy->delete($physio, $otherCustom))->toBeFalse();
});

it('denies patient access to templates', function (): void {
    $patient = makeTemplateUser(30, UserRole::Patient);
    $template = makeTemplate(10, null, TemplateType::System, true, true);
    $policy = new TemplatePolicy;

    expect($policy->viewAny($patient))->toBeFalse()
        ->and($policy->create($patient))->toBeFalse()
        ->and($policy->view($patient, $template))->toBeFalse()
        ->and($policy->update($patient, $template))->toBeFalse()
        ->and($policy->delete($patient, $template))->toBeFalse();
});
