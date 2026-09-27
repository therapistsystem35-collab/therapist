<?php

declare(strict_types=1);

use App\Core\Logging\FilterApplyBrowserDebug;

it('builds a DevTools script that scopes to the filter screen and stores the last payload', function (): void {
    $script = FilterApplyBrowserDebug::script([
        'screen' => 'admin.patients',
        'conditions' => ['search' => '*'],
        'queries' => [
            ['sql' => 'select 1', 'bindings' => [], 'time_ms' => 1.5],
        ],
        'returned' => ['total' => 0],
    ]);

    expect($script)
        ->toContain('[TheraLink] filter.apply')
        ->toContain('admin.patients')
        ->toContain('window.__theralinkLastFilterApply')
        ->toContain('console.groupCollapsed')
        ->toContain('console.table');
});
