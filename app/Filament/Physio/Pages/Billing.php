<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Billing extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'Billing';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'billing';

    public function getTitle(): string
    {
        return 'Billing';
    }

    public function getSubheading(): ?string
    {
        return 'Manage your subscription and payment information.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // SECTION 1 — PAGE HEADER
            Section::make()
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])
                        ->schema([
                            Grid::make(1)->schema([
                                Text::make('Billing')
                                    ->size(TextSize::Large)
                                    ->weight(FontWeight::Bold),
                                Text::make('Manage your subscription and payment information.')
                                    ->size(TextSize::Small)
                                    ->color('gray'),
                            ]),
                            Html::make(fn () => $this->renderHeaderActions()),
                        ])
                        ->columns(['default' => 1, 'lg' => 2]),
                ]),

            // SECTION 2 — CURRENT PLAN + SECTION 3 — PAYMENT METHOD (two columns)
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema([
                    Section::make('Current Plan')
                        ->contained()
                        ->description('Your active subscription.')
                        ->schema($this->getCurrentPlanSchema()),
                    Section::make('Payment Method')
                        ->contained()
                        ->description('Card on file.')
                        ->schema($this->getPaymentMethodSchema()),
                ]),

            // SECTION 4 — BILLING HISTORY
            Section::make('Billing History')
                ->contained()
                ->schema($this->getBillingHistoryTableSchema()),
        ]);
    }

    protected function renderHeaderActions(): string
    {
        $svg = fn (string $path) => '<svg class="fi-btn-icon shrink-0" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '"/></svg>';
        $arrowUp = 'M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 011.414-1.518l2.307-2.24L2.25 18z';

        return '<div class="flex flex-wrap items-center justify-end gap-2">'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm gap-1.5 px-3 py-2 text-sm inline-flex items-center font-semibold rounded-lg bg-primary-600 text-white">' . $svg($arrowUp) . ' Upgrade Plan</button>'
            . '</div>';
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    protected function getCurrentPlanSchema(): array
    {
        $features = [
            'Unlimited Patients',
            'Exercise Library',
            'Templates Builder',
            'Appointments Calendar',
            'Analytics',
        ];

        return [
            Grid::make(['default' => 2])->schema([
                Text::make('Plan')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Professional')->size(TextSize::Small)->color('gray'),
            ]),
            Grid::make(['default' => 2])->schema([
                Text::make('Price')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('$30 / month')->size(TextSize::Small)->color('gray'),
            ]),
            Grid::make(['default' => 2])->schema([
                Text::make('Next Billing Date')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('July 1, 2026')->size(TextSize::Small)->color('gray'),
            ]),
            Grid::make(['default' => 2])->schema([
                Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Active')->size(TextSize::Small)->badge()->color('success'),
            ]),
            Text::make('Features')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            ...array_map(fn (string $f): Text => Text::make($f)->size(TextSize::Small)->color('gray'), $features),
            Html::make(fn () => $this->renderPlanActions()),
        ];
    }

    protected function renderPlanActions(): string
    {
        return '<div class="flex flex-wrap items-center gap-2 pt-2 mt-2 border-t border-gray-200 dark:border-gray-700">'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm fi-btn-outline px-3 py-2 text-sm rounded-lg font-medium">Upgrade Plan</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-color-gray fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Cancel Subscription</button>'
            . '</div>';
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    protected function getPaymentMethodSchema(): array
    {
        return [
            Grid::make(['default' => 2])->schema([
                Text::make('Card Type')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Visa')->size(TextSize::Small)->color('gray'),
            ]),
            Grid::make(['default' => 2])->schema([
                Text::make('Last 4 digits')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('4242')->size(TextSize::Small)->color('gray'),
            ]),
            Grid::make(['default' => 2])->schema([
                Text::make('Expiry')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('12/27')->size(TextSize::Small)->color('gray'),
            ]),
            Html::make(fn () => $this->renderPaymentActions()),
        ];
    }

    protected function renderPaymentActions(): string
    {
        return '<div class="flex flex-wrap items-center gap-2 pt-2 mt-2 border-t border-gray-200 dark:border-gray-700">'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm fi-btn-outline px-3 py-2 text-sm rounded-lg font-medium">Update Payment Method</button>'
            . '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-gray fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Add New Card</button>'
            . '</div>';
    }

    /** @return array<int, \Filament\Schemas\Components\Grid> */
    protected function getBillingHistoryTableSchema(): array
    {
        $invoices = [
            ['id' => 'INV-0012', 'date' => 'June 1, 2026', 'amount' => '$30', 'status' => 'Paid', 'color' => 'success'],
            ['id' => 'INV-0011', 'date' => 'May 1, 2026', 'amount' => '$30', 'status' => 'Paid', 'color' => 'success'],
            ['id' => 'INV-0010', 'date' => 'April 1, 2026', 'amount' => '$30', 'status' => 'Paid', 'color' => 'success'],
        ];

        $header = Grid::make(['default' => 2, 'md' => 5])
            ->schema([
                Text::make('Invoice ID')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Date')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Amount')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Action')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            ]);

        $rowSchemas = array_map(fn (array $row): Grid => Grid::make(['default' => 2, 'md' => 5])
            ->schema([
                Text::make($row['id'])->size(TextSize::Small),
                Text::make($row['date'])->size(TextSize::Small)->color('gray'),
                Text::make($row['amount'])->size(TextSize::Small)->color('gray'),
                Text::make($row['status'])->size(TextSize::Small)->badge()->color($row['color']),
                Html::make(fn () => '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-primary fi-btn-size-sm px-2.5 py-1.5 text-xs rounded-lg">Download Invoice</button>'),
            ]), $invoices);

        return array_merge([$header], $rowSchemas);
    }
}
