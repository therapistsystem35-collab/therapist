<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->patient()->state(fn (): array => [
                'phone' => fake()->unique()->e164PhoneNumber(),
            ]),
            'file_no' => 'P-'.fake()->unique()->numerify('####'),
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->boolean(30) ? fake()->firstName() : null,
            'last_name' => fake()->lastName(),
            'mother_name' => null,
            'father_name' => null,
            'nationality' => null,
            'gender' => fake()->randomElement(['male', 'female']),
            'dob' => fake()->date(),
            'family_tel' => null,
            'email' => null,
            'address' => fake()->boolean(50) ? fake()->address() : null,
            'profession' => null,
            'educational_level' => null,
            'marital_status' => null,
            'nb_children' => null,
            'reffered_by' => null,
            'referred_date' => null,
            'diagnosis' => null,
            'first_visit_date' => null,
            'note' => null,
        ];
    }
}
