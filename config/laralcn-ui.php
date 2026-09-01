<?php

declare(strict_types=1);

return [
    'components_path' => 'resources/views/components/laralcn',
    'prefix' => 'laralcn',
    'theme' => 'css-variables',
    'registry_url' => env(
        'LARALCN_UI_REGISTRY_URL',
        'https://raw.githubusercontent.com/Abdulkader-Safi/LaralCN-UI/main/registry',
    ),
    'js' => 'alpine',
    'css_path' => 'resources/css/laralcn-tokens.css',
];
