<?php

/**
 * HTTP error and maintenance pages (resources/js/site/pages/ErrorPage.tsx).
 */
return [
    'page_title' => ':code - :heading | :app',

    'pages' => [
        'bad_request' => [
            'heading' => 'Bad Request',
            'message' => 'The request couldn\'t be understood. Check the address or the form and try again.',
        ],
        'method_not_allowed' => [
            'heading' => 'Method Not Allowed',
            'message' => 'This page can\'t be opened that way. Go back and use the app\'s links and buttons.',
        ],
        'gone' => [
            'heading' => 'Page Gone',
            'message' => 'This page has been removed and is no longer available.',
        ],
        'payload_too_large' => [
            'heading' => 'Upload Too Large',
            'message' => 'The file or form you sent is too large. Files can be up to 20 MB.',
        ],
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

    /*
    | The 404 page (resources/js/site/errors/notFound). Production's 404 is English even on /ar/ URLs, so lang/ar holds the
    | same text on purpose and the rendered page is identical in both languages.
    */
    'not_found' => [
        'title' => '404 - Page Not Found | :app',
        'logo_alt' => 'TheraLink',
        'code' => 'Error 404',
        'heading' => 'This page pulled a muscle.',
        'message' => "The page you are looking for does not exist or has moved. Let's get you back on track.",
        'back_to_home' => 'Back to home',
        'back_to_dashboard' => 'Back to dashboard',
        'go_back' => 'Go back',
        'spine_title' => 'Side view of a human spine with its natural S curve: neck, upper back, lower back, sacrum and tailbone',
        'game_help' => 'Rotate and drag the :count loose :noun back into place.',
        'game_bone' => 'bone',
        'game_bones' => 'bones',
        'game_tip' => 'Tap a bone to turn it. It only fits upright, in its own gap.',
        'game_keys' => 'Keys: R or Space turns, arrows move (Shift for bigger steps), Enter drops, Esc returns it to the tray.',
        'shuffle' => 'Shuffle again',
        'stretch_toggle' => 'Try a :seconds second neck stretch',
        'stretch_title' => 'Neck stretch',
        'seconds' => 'seconds',
        'done' => 'All done. Your neck thanks you.',
        'restart' => 'Start again',
        'steps' => [
            'tilt_right' => ['name' => 'Tilt right', 'text' => 'Slowly tilt your right ear toward your right shoulder.'],
            'tilt_left' => ['name' => 'Tilt left', 'text' => 'Come back to center, then tilt your left ear toward your left shoulder.'],
            'chin' => ['name' => 'Chin to chest', 'text' => 'Gently lower your chin toward your chest and breathe out.'],
            'roll' => ['name' => 'Neck roll', 'text' => 'Lift your head and roll it in a slow, gentle circle.'],
        ],
    ],
];
