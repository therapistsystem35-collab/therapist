<?php

declare(strict_types=1);

it('deprecated Patients phone and document-storage aliases resolve to kernel classes', function (): void {
    expect(class_exists(\App\Domains\Patients\Support\PhoneE164Normalizer::class))->toBeTrue()
        ->and(class_exists(\App\Domains\Patients\Support\PhoneNumberRules::class))->toBeTrue()
        ->and(class_exists(\App\Domains\Patients\Support\PatientDocumentStorage::class))->toBeTrue();

    expect((new ReflectionClass(\App\Domains\Patients\Support\PhoneE164Normalizer::class))->getName())
        ->toBe(\App\Domains\Users\Support\PhoneE164Normalizer::class);
    expect((new ReflectionClass(\App\Domains\Patients\Support\PhoneNumberRules::class))->getName())
        ->toBe(\App\Domains\Users\Support\PhoneNumberRules::class);
    expect((new ReflectionClass(\App\Domains\Patients\Support\PatientDocumentStorage::class))->getName())
        ->toBe(\App\Domains\Storage\Support\PatientDocumentStorage::class);
});
