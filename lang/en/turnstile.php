<?php

// The Cloudflare Turnstile bot check (components/turnstile-scripts, booking/partials/turnstile).
return [
    // On the submit button until the check is done (booking pages).
    'checking' => 'Checking…',
    'checking_status' => 'Checking that you are a person…',
    // Said once when the button is pressed before the check is done: nothing to do, it sends by itself.
    'held' => 'One moment. Your details will be sent as soon as the check is done.',
    'interactive' => 'Please complete the check above to continue.',
    'expired' => 'The check ran out. Checking again…',
    'failed' => 'We could not check that you are a person. Press Try again. If it keeps happening, check your connection and reload the page.',
    'try_again' => 'Try again',
];
