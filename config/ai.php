<?php

return [

    'default' => 'gemini',
    'default_for_images' => 'gemini',
    'default_for_audio' => 'openai',
    'default_for_transcription' => 'openai',
    'default_for_embeddings' => 'gemini',
    'default_for_reranking' => 'cohere',
    'default_for_classification' => 'typesafe',

    'caching' => [
        'embeddings' => [
            'cache' => true,
            'store' => env('CACHE_STORE', 'database'),
            'individually' => true,
        ],
    ],

    'providers' => [
        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
            'models' => [
                'text' => [
                    'default' => env('GEMINI_TEXT_MODEL', 'gemini-3-flash-preview'),
                    'cheapest' => 'gemini-3-flash-preview',
                    'smartest' => 'gemini-3-flash-preview',
                ],
                'embeddings' => [
                    'default' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
                    'dimensions' => 768,
                ],
            ],
        ],
    ],

];
