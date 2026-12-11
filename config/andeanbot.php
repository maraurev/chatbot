<?php

/*
| Datos de la plataforma AndeanBot (no de cada empresa cliente).
| Se usan en las páginas públicas, como la política de privacidad.
*/
return [
    'name' => env('PLATFORM_NAME', 'AndeanBot'),
    'legal_name' => env('PLATFORM_LEGAL_NAME', 'AndeanBot E.I.R.L.'),
    'email' => env('PLATFORM_EMAIL', 'admin@andeanbot.com'),
    'domain' => env('PLATFORM_DOMAIN', 'andeanbot.com'),

    // Segundos que espera el bot para juntar mensajes seguidos del cliente antes de responder
    'group_seconds' => (int) env('CHATBOT_GROUP_SECONDS', 4),
    // API key de respaldo si no se configuró en el panel
    'ai_api_key' => env('AI_API_KEY'),
];
