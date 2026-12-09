<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],


    // OCR local con Ollama (modelo GLM-OCR): corre en la misma máquina, sin costo por uso
    'ollama' => [
        'url' => env('OLLAMA_URL'),
        'ocr_model' => env('OLLAMA_OCR_MODEL', 'glm-ocr'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 300),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_OCR_MODEL', 'claude-sonnet-5-5'),
    ],

    // OCR de texto (https://freeocr.ai): ~$0.002 por imagen
    'freeocr' => [
        'key' => env('FREEOCR_API_KEY'),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'vision_model' => env('GROQ_VISION_MODEL', 'qwen/qwen3.8-27b'),
    ],


    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
