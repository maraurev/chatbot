<?php

/*
| Multiempresa: un solo código, una base de datos por empresa y un subdominio para cada una.
| Con TENANCY_ENABLED=false (por defecto) el sistema funciona como una sola empresa,
| igual que antes (útil en local y en los tests).
*/
return [
    'enabled' => (bool) env('TENANCY_ENABLED', false),

    // Dominio principal: aquí vive el panel de AndeanBot (/admin). Cada empresa usa <subdominio>.<dominio>
    'central_domain' => env('CENTRAL_DOMAIN', 'localhost'),

    // Nombre de las bases de datos de cada empresa: andeanbot_<subdominio>
    'database_prefix' => env('TENANT_DB_PREFIX', 'andeanbot_'),

    // Subdominios que no se pueden usar para empresas
    'reserved' => ['www', 'admin', 'api', 'app', 'mail', 'webhook', 'panel', 'soporte', 'static', 'cdn'],
];
