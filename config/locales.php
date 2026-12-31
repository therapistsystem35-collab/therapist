<?php

declare(strict_types=1);

return [
    /*
    | French on the public pages and the physio portal. While false, `fr` is not a
    | supported locale: /fr URLs 404, a `fr` cookie or user setting reads as English,
    | and no language switcher offers it.
    */
    'french_enabled' => (bool) env('FRENCH_ENABLED', false),
];
