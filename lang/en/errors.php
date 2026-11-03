<?php

/**
 * HTTP error and maintenance pages (resources/js/site/pages/ErrorPage.tsx). Track D of
 * 8-react-only-frontend-plan.md; was resources/views/errors/*.blade.php.
 */
return [
    'page_title' => ':code - :heading | :app',

    'pages' => [
        'unauthorized' => [
            'heading' => 'Unauthorized',
            'message' => 'You need to be authenticated to access this resource.',
        ],
        'payment_required' => [
            'heading' => 'Payment Required',
            'message' => 'This resource requires payment or subscription to access.',
        ],
        'forbidden' => [
            'heading' => 'Forbidden',
            'message' => "You don't have permission to access this resource.",
        ],
        'not_found' => [
            'heading' => 'Page Not Found',
            'message' => "The page you're looking for doesn't exist or has been moved.",
        ],
        'page_expired' => [
            'heading' => 'Page Expired',
            'message' => 'This page’s security token expired. Refresh to continue — you are usually still signed in.',
        ],
        'too_many_requests' => [
            'heading' => 'Too Many Requests',
            'message' => "You've made too many requests. Please wait a moment before trying again.",
        ],
        'server_error' => [
            'heading' => 'Server Error',
            'message' => "Something went wrong on our end. We're working to fix it. Please try again later.",
        ],
        'bad_gateway' => [
            'heading' => 'Server Not Responding',
            'message' => "Our server isn't responding right now. Please try again in a moment.",
        ],
        'service_unavailable' => [
            'heading' => 'Service Unavailable',
            'message' => "We're temporarily down for maintenance. We'll be back shortly.",
        ],
    ],

    'actions' => [
        'go_to_login' => 'Go to Login',
        'back_to_login' => 'Go Back to Login',
        'return_to_login' => 'Return to Login',
        'go_to_dashboard' => 'Go to your dashboard',
        'sign_out' => 'Sign out',
        'refresh' => 'Refresh Page',
        'wait_and_retry' => 'Wait and Retry',
        'try_again' => 'Try Again',
    ],
];
