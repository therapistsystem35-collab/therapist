<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

interface IAdminAnalyticsRepository
{
    /** @return array{plans: list<array{id:int,name:string}>, therapists: list<array{id:int,name:string}>} */
    public function filterOptions(): array;
}
