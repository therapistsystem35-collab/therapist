<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * @deprecated Use {@see \App\Domains\Users\Support\PhoneE164Normalizer}
 */
class_alias(
    \App\Domains\Users\Support\PhoneE164Normalizer::class,
    \App\Domains\Patients\Support\PhoneE164Normalizer::class,
);
