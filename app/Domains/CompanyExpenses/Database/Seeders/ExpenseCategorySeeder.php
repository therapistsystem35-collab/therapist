<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Database\Seeders;

use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ExpenseCategorySeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'Hosting/Server',
            'Twilio',
            'API & Software Subscriptions',
            'Domain & DNS',
            'Design',
            'Freelance Development',
            'Business Cards & Branding',
            'Other',
        ];

        foreach ($defaults as $name) {
            $slug = Str::slug($name);

            ExpenseCategory::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'is_active' => true,
                ],
            );
        }
    }
}
