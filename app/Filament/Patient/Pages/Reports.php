<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use BackedEnum;
use Filament\Pages\Page;

class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected string $view = 'filament.patient.pages.reports';

    protected static ?string $title = 'My Reports';

    protected static ?int $navigationSort = 2;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
    }
}
