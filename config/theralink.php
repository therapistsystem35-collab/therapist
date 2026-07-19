<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Public contact form
    |--------------------------------------------------------------------------
    |
    | Destination inbox for public "Contact Us" submissions. Kept in env only
    | (never committed) so the recipient address is not exposed in source.
    |
    */

    'contact' => [
        'inbox_address' => env('CONTACT_INBOX_ADDRESS'),
    ],

];
