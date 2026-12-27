<?php

declare(strict_types=1);

namespace Database\Seeders\FullDemo;

use Database\Seeders\FullDemoDatasetSeeder;

/**
 * Scale knobs for {@see FullDemoDatasetSeeder}.
 *
 * Env:
 * - FULL_DEMO_SCALE=smoke|full (default: full)
 * - FULL_DEMO_THERAPISTS / FULL_DEMO_PATIENTS / FULL_DEMO_PHYSIO_PATIENTS overrides
 * - FULL_DEMO_FORCE=1 wipe prior full-demo-* rows then reseed
 */
final class FullDemoScale
{
    public const string MARKER_PREFIX = 'full-demo-';

    public const string DATE_START = '2026-01-01';

    public const string DATE_END = '2026-08-06';

    public function __construct(
        public readonly int $therapistCount,
        public readonly int $patientCount,
        public readonly int $physioPatientTarget,
        public readonly bool $force,
        public readonly string $label,
    ) {}

    public static function fromEnvironment(): self
    {
        $scale = strtolower((string) env('FULL_DEMO_SCALE', 'full'));
        $force = filter_var(env('FULL_DEMO_FORCE', false), FILTER_VALIDATE_BOOLEAN);

        if ($scale === 'smoke') {
            return new self(
                therapistCount: max(1, (int) env('FULL_DEMO_THERAPISTS', 5)),
                patientCount: max(1, (int) env('FULL_DEMO_PATIENTS', 50)),
                physioPatientTarget: max(1, (int) env('FULL_DEMO_PHYSIO_PATIENTS', 18)),
                force: $force,
                label: 'smoke',
            );
        }

        return new self(
            therapistCount: max(1, (int) env('FULL_DEMO_THERAPISTS', 50)),
            patientCount: max(1, (int) env('FULL_DEMO_PATIENTS', 1200)),
            physioPatientTarget: max(1, (int) env('FULL_DEMO_PHYSIO_PATIENTS', 70)),
            force: $force,
            label: 'full',
        );
    }
}
