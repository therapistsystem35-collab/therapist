<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FileUsage>
 */
class FileUsageFactory extends Factory
{
    protected $model = FileUsage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $owner = User::factory()->therapist();
        $size = fake()->numberBetween(50_000, 5_000_000);
        $name = fake()->randomElement(['scan.pdf', 'xray.jpg', 'referral.pdf', 'assessment.docx']);

        return [
            'user_id' => $owner,
            'uploaded_by' => $owner,
            'source_type' => fake()->randomElement(['patient_document', 'injury_document', 'session_document']),
            'source_id' => fake()->numberBetween(1, 9999),
            'file_name' => $name,
            'file_size' => $size,
            'file_path' => 'demo/'.fake()->uuid().'/'.$name,
        ];
    }
}
