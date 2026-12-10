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
];
