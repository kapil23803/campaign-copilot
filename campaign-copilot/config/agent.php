<?php

return [
    // Any OpenAI-compatible provider. Defaults to Gemini's free tier.
    'base_url' => env('LLM_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
    'api_key' => env('LLM_API_KEY'),
    'model' => env('LLM_MODEL', 'gemini-2.0-flash'),
    'max_steps' => 6,   // max model<->tool round trips per admin message
    'history' => 20,    // chat messages sent back to the model
];
