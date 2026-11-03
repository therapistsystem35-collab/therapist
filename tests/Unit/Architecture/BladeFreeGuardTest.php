<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Blade-free guard (R1, R2)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, Z.2).
|
| Report mode until phase Z: blade_views, view_calls, site_css_lines and
| dompdf_refs may only go down (ceilings in react-only-ceilings.php).
| Strict in Z: no resources/views, no view call, every count 0.
|
*/

require_once dirname(__DIR__, 2).'/Support/ReactOnlyDebt.php';

test('blade and dompdf counts stay at or below their S0 ceilings', function (string $name): void {
    $count = reactOnlyDebtCounts()[$name];
    $ceiling = reactOnlyDebtCeilings()[$name];

    expect($count)->toBeLessThanOrEqual(
        $ceiling,
        "{$name} went up to {$count} (ceiling {$ceiling}). Do not add Blade views, view calls, site CSS or dompdf code.",
    );
})->with(['blade_views', 'view_calls', 'site_css_lines', 'dompdf_refs']);

test('every react-only counter has a ceiling', function (): void {
    expect(array_keys(reactOnlyDebtCeilings()))->toEqualCanonicalizing(REACT_ONLY_DEBT_NAMES);
});

test('ui debt script prints the same react-only counts as the php guard', function (): void {
    expect(reactOnlyDebtScriptCounts())->toBe(reactOnlyDebtCounts());
});

test('the view call pattern skips method names and regex text', function (): void {
    $source = <<<'PHP'
        public function view(User $user): bool {}
        $this->view($user);
        $service->overview($period);
        $action->preview($id);
        ->where('path', '^(?!exports(?:/|$)|view(?:/|$)).*')
        return view('spa');
        return response()
            ->view('public.contact', $data, 429);
        View::composer('booking.layout', Composer::class);
        Route::view('/about', 'public.about');
        Pdf::loadView('exports.case-report', []);
        view()->share('cspNonce', $nonce);
        PHP;

    expect(preg_match_all(REACT_ONLY_VIEW_CALL_PATTERN, $source))->toBe(6);
});

test('no blade view, view call, site css or dompdf reference is left', function (): void {
    $root = reactOnlyDebtRoot();

    expect(is_dir($root.'/resources/views'))->toBeFalse()
        ->and(is_dir($root.'/public/css'))->toBeFalse()
        ->and(array_filter(reactOnlyDebtCounts()))->toBe([]);
})->skip('Strict in phase Z of 8-react-only-frontend-plan.md');
