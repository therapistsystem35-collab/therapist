<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Billing extends Page
{
    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-credit-card';
    }

    protected static ?string $navigationLabel = 'Billing';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'billing';

    public static function getNavigationGroup(): ?string
    {
        return 'System';
    }

    public function getTitle(): string
    {
        return 'Billing & Payments';
    }

    public function content(Schema $schema): Schema
    {
        $payments = $this->getDummyPayments();

        $tableRows = array_merge(
            [
                Grid::make(['default' => 2, 'md' => 6])
                    ->schema([
                        Text::make('Invoice #')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Client')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Amount')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Payment Method')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Date')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    ]),
            ],
            array_map(fn (array $p): Grid => Grid::make(['default' => 2, 'md' => 6])
                ->schema([
                    Text::make($p['invoice'])->size(TextSize::Small),
                    Text::make($p['client'])->size(TextSize::Small)->color('gray'),
                    Text::make($p['amount'])->size(TextSize::Small)->color('gray'),
                    Text::make($p['status'])->size(TextSize::Small)->badge()->color(
                        match ($p['status']) {
                            'Paid' => 'success',
                            'Pending' => 'primary',
                            'Overdue' => 'gray',
                            default => 'primary',
                        }
                    ),
                    Text::make($p['method'])->size(TextSize::Small)->color('gray'),
                    Text::make($p['date'])->size(TextSize::Small)->color('gray'),
                ]), $payments)
        );

        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('Invoices, payments, and subscription plans.')->size(TextSize::Small)->color('gray'),
                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])
                        ->schema([
                            Section::make()->contained()->icon('heroicon-o-currency-dollar')->iconColor('primary')
                                ->schema([
                                    Text::make('$45,230')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Revenue')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-document-check')->iconColor('primary')
                                ->schema([
                                    Text::make('38')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Paid Invoices')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-clock')->iconColor('primary')
                                ->schema([
                                    Text::make('5')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Pending Payments')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-exclamation-triangle')->iconColor('primary')
                                ->schema([
                                    Text::make('2')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Overdue Payments')->size(TextSize::Small)->color('gray'),
                                ]),
                        ]),
                    Section::make('Payments')
                        ->contained()
                        ->schema($tableRows),
                    Section::make('Subscription Plans')
                        ->contained()
                        ->schema([
                            Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Section::make()->contained()->schema([
                                        Text::make('Basic')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                                        Text::make('$99/month')->size(TextSize::Small)->color('gray'),
                                        Text::make('Up to 50 patients')->size(TextSize::ExtraSmall)->color('gray'),
                                    ]),
                                    Section::make()->contained()->schema([
                                        Text::make('Professional')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                                        Text::make('$199/month')->size(TextSize::Small)->color('gray'),
                                        Text::make('Up to 200 patients')->size(TextSize::ExtraSmall)->color('gray'),
                                    ]),
                                    Section::make()->contained()->schema([
                                        Text::make('Enterprise')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                                        Text::make('$399/month')->size(TextSize::Small)->color('gray'),
                                        Text::make('Unlimited patients')->size(TextSize::ExtraSmall)->color('gray'),
                                    ]),
                                ]),
                        ]),
                ]),
        ]);
    }

    /** @return array<int, array{invoice: string, client: string, amount: string, status: string, method: string, date: string}> */
    protected function getDummyPayments(): array
    {
        return [
            ['invoice' => 'INV-001', 'client' => 'Dr. Sarah Johnson', 'amount' => '$1,200', 'status' => 'Paid', 'method' => 'Card', 'date' => '2024-01-15'],
            ['invoice' => 'INV-002', 'client' => 'Dr. Michael Chen', 'amount' => '$980', 'status' => 'Paid', 'method' => 'Bank Transfer', 'date' => '2024-01-14'],
            ['invoice' => 'INV-003', 'client' => 'Clinic North', 'amount' => '$2,500', 'status' => 'Pending', 'method' => '—', 'date' => '2024-01-20'],
            ['invoice' => 'INV-004', 'client' => 'Dr. Emily Rodriguez', 'amount' => '$750', 'status' => 'Overdue', 'method' => '—', 'date' => '2024-01-05'],
            ['invoice' => 'INV-005', 'client' => 'Dr. Ahmed Al-Mansouri', 'amount' => '$1,100', 'status' => 'Paid', 'method' => 'Card', 'date' => '2024-01-12'],
        ];
    }
}
