<?php

declare(strict_types=1);

use App\Domains\SystemLoggings\Services\AuditLogService;
use Illuminate\Support\Facades\Auth;

it('nulls actor id when the referenced user no longer exists', function (): void {
    Auth::shouldReceive('id')->once()->andReturn(99999);

    $log = app(AuditLogService::class)->log('test.stale_actor');

    expect($log->user_id)->toBeNull();
});
