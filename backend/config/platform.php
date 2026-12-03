<?php

/*
 * Configurações próprias da plataforma Taigo Meireles.
 */
return [

    // Endereços das aplicações Angular (usados nos links enviados por e-mail).
    'site_url' => rtrim((string) env('SITE_URL', 'http://localhost:4200'), '/'),
    'admin_url' => rtrim((string) env('ADMIN_URL', 'http://localhost:4201'), '/'),

    // index.html do build do site Angular, usado pela meta dinâmica (P-16, opção C).
    // Sem o arquivo, o servidor devolve um HTML mínimo com a mesma meta.
    'site_index_path' => env('SITE_INDEX_PATH', base_path('../frontend/dist/site/browser/index.html')),

    // Indexação por buscadores: desligada fora de produção (robots.txt e meta robots).
    'site_indexable' => (bool) env('SITE_INDEXABLE', false),

    // Segmento das páginas de obra por idioma: /pt/obras/{slug}, /en/artworks/{slug}.
    'artwork_segment' => ['pt-BR' => 'obras', 'en' => 'artworks', 'es' => 'obras'],

    // Itens por página na galeria e em "disponíveis" (docs/06 §7.2).
    'gallery_per_page' => 24,

    // Formulário de contato: tempo mínimo (s) entre abrir e enviar; menos que isso é robô.
    'contact_min_seconds' => (int) env('CONTACT_MIN_SECONDS', 3),

    // Proxies confiáveis (Caddy em produção): IPs/redes separados por vírgula, "*" ou vazio.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Fuso usado no painel e nos cortes diários das métricas (P-17).
    'timezone' => env('SITE_TIMEZONE', 'America/Sao_Paulo'),

    // Métricas: país por IP com base local (P-19). "none" = país desconhecido;
    // "mmdb" = arquivo DB-IP Lite/GeoLite2 em "path", atualizado por "php artisan geoip:update".
    'geoip' => [
        'driver' => env('GEOIP_DRIVER', 'none'),
        'path' => env('GEOIP_PATH', storage_path('app/private/geoip/country.mmdb')),
    ],

    // Limite de upload de imagens e PDFs, em MB (P-30).
    'media_max_upload_mb' => (int) env('MEDIA_MAX_UPLOAD_MB', 30),

    // Regras de senha dos administradores.
    'password_min_length' => 12,

    // Login: tentativas permitidas por e-mail + IP antes do bloqueio temporário.
    'login_max_attempts' => 5,
    'login_decay_seconds' => 60,

];
