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
    | "Realign the spine" puzzle
    |--------------------------------------------------------------------------
    |
    | game_displaced_count vertebrae (spread over the neck, upper back and
    | lower back; at most 8) are lifted into a shuffled tray beside the spine,
    | each turned 90, 180 or 270 degrees. Distances are in SVG user units of
    | the spine drawing (about 391 tall, drawn at roughly one pixel per unit).
    | A dropped bone lands only when it is upright and its centre is within
    | game_snap_distance of its own gap; otherwise it goes back to the tray.
    | An arrow key moves a focused bone by game_key_step (four times that with
    | Shift). If nobody touches the puzzle for game_idle_hint_seconds, one
    | loose bone wobbles once as a hint.
    |
    */
    'game_displaced_count' => 6,

    'game_snap_distance' => 9,

    'game_key_step' => 4,

    'game_idle_hint_seconds' => 4,

];
