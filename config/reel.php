<?php

/*
 * Prototype of the video reel of an approved proposal (demo of 14/12/2026, outside the 1.0 scope):
 * the clips of Infront with the data of the frozen version over them and a recap at the end.
 * Off unless REEL_ENABLED=true; the clips are read from REEL_CLIPS_PATH and never committed.
 */
return [
    'enabled' => (bool) env('REEL_ENABLED', false),

    'clips_path' => env('REEL_CLIPS_PATH') ?: null,

    // File names in REEL_CLIPS_PATH: the emotional intro (also the soundtrack and the closing
    // logo) and one clip per LED format code. A format without a clip uses the intro.
    'clips' => [
        'intro' => env('REEL_CLIP_INTRO', 'clip emozionale serie a_20240409_clean.mp4'),
        'formats' => [
            'FILA_1' => 'Clip Sponsor LED_1A FILA LED.mp4',
            'FILA_2' => 'Clip Sponsor LED_2A FILA LED_.mp4',
            'JUMBO' => 'Clip Sponsor LED_JUMBO_.mp4',
            'DOMINATION' => 'Clip Sponsor LED_DOMINATION_.mp4',
            'VIRTUAL' => 'Clip Sponsor VIRTUAL LED.mp4',
        ],
    ],

    'ffmpeg_binary' => env('REEL_FFMPEG_BINARY', 'ffmpeg'),

    'output_path' => env('REEL_OUTPUT_PATH', storage_path('app/private/reels')),

    'work_path' => env('REEL_WORK_PATH', storage_path('framework/reels')),

    // Seconds of the timeline at 25 fps.
    'fps' => 25,
];
