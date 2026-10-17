<?php

declare(strict_types=1);

return [
    /*
    | While false the blog is English only: Arabic blog URLs redirect to their
    | English equivalent and the Arabic admin controls are hidden.
    */
    'arabic_enabled' => (bool) env('BLOG_ARABIC_ENABLED', false),
];
