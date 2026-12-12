<?php

/*
 * AI dictation of a new proposal (demo prototype, branch demo/dettatura-ai): the agent speaks or
 * writes the proposal and the portal fills the configurator. Off unless DEMO_AI_DICTATION=true.
 * Without ANTHROPIC_API_KEY (or when the API does not answer) a simulated interpreter is used.
 */
return [
    'enabled' => (bool) env('DEMO_AI_DICTATION', false),
    'api_key' => env('ANTHROPIC_API_KEY'),
    'model' => env('DICTATION_MODEL', 'claude-opus-5-5'),
    'effort' => env('DICTATION_EFFORT', 'low'),
    'timeout' => (int) env('DICTATION_TIMEOUT', 30),
    'max_length' => 1000,
];
