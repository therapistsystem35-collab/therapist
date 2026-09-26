<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

final class SectionPaginationHelper
{
    public static function lastPage(int $total, int $perPage): int
    {
        return max(1, (int) ceil($total / max(1, $perPage)));
    }

    public static function effectivePage(int $page, int $lastPage): int
    {
        return max(1, min($page, $lastPage));
    }

    public static function rowOffset(int $effectivePage, int $perPage): int
    {
        return ($effectivePage - 1) * $perPage;
    }

    public static function clampPage(int $page, int $total, int $perPage): int
    {
        $lastPage = self::lastPage($total, $perPage);

        return max(1, min($page, $lastPage));
    }
}
