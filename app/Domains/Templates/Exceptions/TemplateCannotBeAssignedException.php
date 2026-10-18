<?php

declare(strict_types=1);

namespace App\Domains\Templates\Exceptions;

use LogicException;

final class TemplateCannotBeAssignedException extends LogicException
{
    public static function templateNotFound(): self
    {
        return new self('Template not found.');
    }

    public static function inactive(): self
    {
        return new self('Inactive templates cannot be assigned.');
    }

    public static function unpublished(): self
    {
        return new self('Draft templates cannot be assigned. Publish the template first.');
    }

    public static function repeatNotAllowed(): self
    {
        return new self('This template is already assigned here. Delete that response before assigning it again.');
    }

    public static function contextMismatch(string $context): self
    {
        return new self(sprintf(
            'Template cannot be assigned to a %s target.',
            $context,
        ));
    }

    public static function caseNotOwned(): self
    {
        return new self('You cannot assign a template to a case you do not own.');
    }

    public static function sessionNotOwned(): self
    {
        return new self('You cannot assign a template to a session you do not own.');
    }

    public static function mutuallyExclusiveScope(): self
    {
        return new self('A form entry cannot be linked to both a case and a session.');
    }

    public static function assignedAtRequired(): self
    {
        return new self('assigned_at is required when creating a form entry assignment.');
    }
}
