<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | None: the app has no Blade views (pages, mail and PDFs are React through
    | the renderer). Only vendor namespaces (framework error and mail
    | fallbacks) register their own view paths.
    */

    'paths' => [],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | Blade compiled templates are stored here. Use storage_path (not realpath)
    | so the path is valid even before the directory is created on disk.
    |
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        storage_path('framework/views')
    ),

];
