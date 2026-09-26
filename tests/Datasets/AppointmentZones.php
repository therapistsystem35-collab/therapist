<?php

declare(strict_types=1);

/*
| Practice zones every appointment engine test runs under.
|
| beirut   — the storage/app zone; the original behaviour.
| freetown — the flip target (UTC+0, no DST).
| toronto  — negative offset with its own DST; catches UTC leaks that a
|            UTC+0 zone would hide.
*/
dataset('engine zones', [
    'beirut' => 'Asia/Beirut',
    'freetown' => 'Africa/Freetown',
    'toronto' => 'America/Toronto',
]);
