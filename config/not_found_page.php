<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Neck stretch timer
    |--------------------------------------------------------------------------
    |
    | Length, in seconds, of the guided neck stretch on the 404 page, split
    | evenly across its four steps. The button label ("Try a 20 second neck
    | stretch") and the countdown both read this value.
    |
    */
    'stretch_seconds' => 20,

    /*
    |--------------------------------------------------------------------------
    | "Realign the spine" game
    |--------------------------------------------------------------------------
    |
    | Distances are in SVG user units of the spine drawing (about 420 tall,
    | drawn at roughly one pixel per unit on desktop). game_displaced_count
    | vertebrae are pushed sideways by a random distance between
    | game_min_offset and game_max_offset. While dragging, one snaps home as
    | soon as a move passes within game_snap_distance of home; letting go
    | within game_release_snap_distance also snaps it (kept below
    | game_min_offset so a click without a drag never counts). An arrow key
    | moves it by game_key_step. If nobody touches the game for
    | game_idle_hint_seconds, one loose vertebra wobbles once as a hint.
    |
    */
    'game_displaced_count' => 4,

    'game_min_offset' => 18,

    'game_max_offset' => 30,

    'game_snap_distance' => 7,

    'game_release_snap_distance' => 12,

    'game_key_step' => 4,

    'game_idle_hint_seconds' => 4,

];
