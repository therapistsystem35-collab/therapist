<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * @deprecated Use {@see \App\Domains\Users\Support\PhoneNumberRules}
 */
class_alias(
    \App\Domains\Users\Support\PhoneNumberRules::class,
    \App\Domains\Patients\Support\PhoneNumberRules::class,
);
