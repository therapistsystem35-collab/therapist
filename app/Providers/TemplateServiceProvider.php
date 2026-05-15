<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Repositories\FormEntryRepository;
use App\Domains\Templates\Repositories\TemplateRepository;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Support\ServiceProvider;

class TemplateServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ITemplateRepository::class, TemplateRepository::class);
        $this->app->bind(ITemplateService::class, TemplateService::class);
        $this->app->bind(IFormEntryRepository::class, FormEntryRepository::class);
        $this->app->bind(IFormEntryService::class, FormEntryService::class);
    }
}
