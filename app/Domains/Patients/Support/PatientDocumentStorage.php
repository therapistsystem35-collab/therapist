<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * @deprecated Use {@see \App\Domains\Storage\Support\PatientDocumentStorage}
 */
class_alias(
    \App\Domains\Storage\Support\PatientDocumentStorage::class,
    \App\Domains\Patients\Support\PatientDocumentStorage::class,
);
