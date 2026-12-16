<?php

declare(strict_types=1);

return [
    // No checkout sells the AI add-on yet, so it is hidden. Turn on with the purchase flow.
    'addons_purchasable' => false,

    // A Whish link with no confirmed payment is asked about on every scheduled run for this many days,
    // then once a day up to the second number, when it is closed (unpaid) or handed to an admin (unknown).
    'whish_recheck_every_run_days' => 7,
    'whish_recheck_daily_until_days' => 30,

    // Do not grant subscription days unless Whish explicitly confirms both fields.
    'whish_require_amount_currency' => env('WHISH_REQUIRE_AMOUNT_CURRENCY', true),
];
