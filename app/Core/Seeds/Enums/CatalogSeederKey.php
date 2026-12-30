<?php

declare(strict_types=1);

namespace App\Core\Seeds\Enums;

use Database\Seeders\AdminAccountSeeder;
use Database\Seeders\FreeTrialPlanSeeder;
use Database\Seeders\PhysicalExamTemplateSeeder;
use Database\Seeders\SubscriptionPlanSeeder;

/**
 * Whitelisted catalog seeders runnable from the admin Seeds page.
 * Never accept free-form seeder class names from the client.
 */
enum CatalogSeederKey: string
{
    case SubscriptionPlans = 'subscription_plans';
    case FreeTrialPlan = 'free_trial_plan';
    case PhysicalExamTemplates = 'physical_exam_templates';
    case AdminAccounts = 'admin_accounts';

    /**
     * @return class-string
     */
    public function seederClass(): string
    {
        return match ($this) {
            self::SubscriptionPlans => SubscriptionPlanSeeder::class,
            self::FreeTrialPlan => FreeTrialPlanSeeder::class,
            self::PhysicalExamTemplates => PhysicalExamTemplateSeeder::class,
            self::AdminAccounts => AdminAccountSeeder::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Subscription plans',
            self::FreeTrialPlan => 'Free pilot plan',
            self::PhysicalExamTemplates => 'ROM / physical exam templates',
            self::AdminAccounts => 'Admin accounts',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Seed Starter and Basic (updated by name) and the Free Trial plan (created only when missing).',
            self::FreeTrialPlan => 'Create the 14-day Free Trial pilot plan: 100 patients, 1 GB, no WhatsApp reminders, online booking or analytics/document exports. Skipped when it already exists.',
            self::PhysicalExamTemplates => 'Seed ROM Assessment, Muscle Strength Assessment, Pain Assessment, and Inspection & Palpation system templates.',
            self::AdminAccounts => 'Seed admin@example.com (and admin2/admin3). Password: password.',
        };
    }

    public function confirmTitle(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Seed subscription plans?',
            self::FreeTrialPlan => 'Create the free pilot plan?',
            self::PhysicalExamTemplates => 'Seed physical exam templates?',
            self::AdminAccounts => 'Seed admin accounts?',
        };
    }

    public function confirmBody(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'This updates Starter and Basic by name; existing plans with those names are overwritten. Free Trial is created only if missing and never overwritten. No duplicates are created.',
            self::FreeTrialPlan => 'This creates the "Free Trial" plan only if no plan has that name. An existing Free Trial plan is left unchanged, including any limits you edited.',
            self::PhysicalExamTemplates => 'This updates the four system case-level templates and their fields by name. Safe to re-run; no duplicates.',
            self::AdminAccounts => 'This creates or updates admin@example.com, admin2@example.com, and admin3@example.com (password: password).',
        };
    }

    public function buttonLabel(): string
    {
        return match ($this) {
            self::SubscriptionPlans => 'Seed subscription plans',
            self::FreeTrialPlan => 'Seed free pilot plan',
            self::PhysicalExamTemplates => 'Seed ROM templates',
            self::AdminAccounts => 'Seed admin accounts',
        };
    }
}
