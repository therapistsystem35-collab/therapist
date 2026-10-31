<?php

declare(strict_types=1);

namespace App\Http\Controllers\Spa;

use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

/**
 * Serves the React SPA shell. Client routes under /app/* are handled by React Router.
 */
final class SpaController extends Controller
{
    public function __invoke(): View
    {
        return view('spa');
    }
}
