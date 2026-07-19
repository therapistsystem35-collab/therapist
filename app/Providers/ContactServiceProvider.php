<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Contact\Repositories\Contracts\IContactSubmissionRepository;
use App\Domains\Contact\Repositories\ContactSubmissionRepository;
use App\Domains\Contact\Services\Contracts\IContactSubmissionService;
use App\Domains\Contact\Services\ContactSubmissionService;
use Illuminate\Support\ServiceProvider;

class ContactServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IContactSubmissionRepository::class, ContactSubmissionRepository::class);
        $this->app->bind(IContactSubmissionService::class, ContactSubmissionService::class);
    }
}
