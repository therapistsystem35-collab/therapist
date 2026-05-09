<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Subscription plan sort order
    |--------------------------------------------------------------------------
    |
    | Inclusive maximum sort_order value (minimum is always 0). Used when
    | resolving collisions: the service assigns the first free integer in
    | [0, plan_sort_order_max].
    |
    */

    'plan_sort_order_max' => 99,

];
