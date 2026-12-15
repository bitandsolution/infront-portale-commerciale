<?php

/*
 * AI dictation of a new proposal (F10-01, D-531): the agent speaks or writes the proposal and the
 * portal fills the configurator. Off unless AI_DICTATION=true (DEMO_AI_DICTATION, the flag of the
 * demo prototype, is still read as a fallback).
 * Without ANTHROPIC_API_KEY (or when the API does not answer) a simulated interpreter is used.
 */
return [
    'enabled' => (bool) env('AI_DICTATION', env('DEMO_AI_DICTATION', false)),
    'api_key' => env('ANTHROPIC_API_KEY'),
    'model' => env('DICTATION_MODEL', 'claude-opus-5-5'),
    'effort' => env('DICTATION_EFFORT', 'low'),
    'timeout' => (int) env('DICTATION_TIMEOUT', 30),
    'max_length' => 1000,
];
