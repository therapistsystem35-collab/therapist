<?php

declare(strict_types=1);

namespace App\Domains\Templates\Policies;

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;

class TemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function view(User $user, Template $template): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return $this->isVisibleToPhysio($template, $user);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function update(User $user, Template $template): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isPhysioTherapist()) {
            return false;
        }

        if ($template->is_default || $template->type === TemplateType::System) {
            return false;
        }

        return (int) $template->user_id === (int) $user->id;
    }

    public function delete(User $user, Template $template): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isPhysioTherapist()) {
            return false;
        }

        if ($template->is_default || $template->type === TemplateType::System) {
            return false;
        }

        return (int) $template->user_id === (int) $user->id;
    }

    private function isVisibleToPhysio(Template $template, User $user): bool
    {
        if ($template->type === TemplateType::System || $template->is_default) {
            return (bool) $template->is_active;
        }

        return (int) $template->user_id === (int) $user->id;
    }
}
