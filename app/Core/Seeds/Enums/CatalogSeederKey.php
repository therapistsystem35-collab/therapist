<?php

declare(strict_types=1);

namespace App\Core\Seeds\Enums;

use Database\Seeders\AdminAccountSeeder;
use Database\Seeders\PhysicalExamTemplateSeeder;
use Database\Seeders\SubscriptionPlanSeeder;

/**
 * Whitelisted catalog seeders runnable from the admin Seeds page.
 * Never accept free-form seeder class names from the client.
 */
enum CatalogSeederKey: string
{
    case SubscriptionPlans = 'subscription_plans';
    case PhysicalExamTemplates = 'physical_exam_templates';
    case AdminAccounts = 'admin_accounts';

    /**
     * @return class-string
     */
    public function seederClass(): string
    {
        return match ($this) {
            self::SubscriptionPlans => SubscriptionPlanSeeder::class,
            self::PhysicalExamTemplates => PhysicalExamTemplateSeeder::class,
            self::AdminAccounts => AdminAccountSeeder::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Subscription plans',
            self::PhysicalExamTemplates => 'ROM / physical exam templates',
            self::AdminAccounts => 'Admin accounts',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Seed Free Trial, Starter, and Basic plans (idempotent by name).',
            self::PhysicalExamTemplates => 'Seed ROM & Strength, Pain Assessment, and Inspection & Palpation system templates.',
            self::AdminAccounts => 'Seed admin@example.com (and admin2/admin3). Password: password.',
        };
    }

    public function confirmTitle(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Seed subscription plans?',
            self::PhysicalExamTemplates => 'Seed physical exam templates?',
            self::AdminAccounts => 'Seed admin accounts?',
        };
    }

    public function confirmBody(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'This updates Free Trial, Starter, and Basic by name. Existing plans with those names are overwritten; no duplicates are created.',
            self::PhysicalExamTemplates => 'This updates the three system case-level templates and their fields by name. Safe to re-run; no duplicates.',
            self::AdminAccounts => 'This creates or updates admin@example.com, admin2@example.com, and admin3@example.com (password: password).',
        };
    }

    public function buttonLabel(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Seed subscription plans',
            self::PhysicalExamTemplates => 'Seed ROM templates',
            self::AdminAccounts => 'Seed admin accounts',
        };
    }

    /**
     * @return list<array{key: string, label: string, description: string, confirm_title: string, confirm_body: string, button_label: string}>
     */
    public static function catalog(): array
    {
        return array_map(
            static fn (self $key): array => [
                'key' => $key->value,
                'label' => $key->label(),
                'description' => $key->description(),
                'confirm_title' => $key->confirmTitle(),
                'confirm_body' => $key->confirmBody(),
                'button_label' => $key->buttonLabel(),
            ],
            self::cases(),
        );
    }
}
