<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class SubscriptionPlans extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'BUSINESS';

    protected string $view = 'filament.admin.pages.subscription-plans';

    protected static ?string $navigationLabel = 'Subscription Plans';

    protected static ?string $title = 'Subscription Plans';

    protected ?string $subheading = 'Configure plans, limits, and pricing tiers for subscribers.';

    protected static ?int $navigationSort = 20;
}
