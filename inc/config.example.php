<?php
/**
 * Configuración de ejemplo. Copiar a inc/config.local.php en el servidor y
 * completar credenciales reales. inc/config.local.php NO se versiona.
 */

declare(strict_types=1);

return [
    'app' => [
        'name' => 'tkt Mady',
        'env' => getenv('TKT_ENV') ?: 'local',
        'debug' => filter_var(getenv('TKT_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL),
        'url' => getenv('TKT_URL') ?: 'http://localhost:8090',
        'timezone' => 'America/Argentina/Buenos_Aires',
        'session_name' => 'TKTMADY_SESS',
        'session_lifetime' => 7200,
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3307',
        'name' => getenv('DB_NAME') ?: 'tkt_mady',
        'user' => getenv('DB_USER') ?: 'tkt',
        'pass' => getenv('DB_PASSWORD') ?: 'tktpass',
        'charset' => 'utf8mb4',
    ],
    'groq' => [
        'base_url' => 'https://api.groq.com/openai/v1',
        'chat_url' => 'https://api.groq.com/openai/v1/chat/completions',
        'models_url' => 'https://api.groq.com/openai/v1/models',
        'timeout' => 25,
        'connect_timeout' => 5,
        'max_tokens' => 700,
        'max_text_chars' => 5000,
        'models_cache_ttl' => 86400,
        'fake' => filter_var(getenv('GROQ_FAKE') ?: 'false', FILTER_VALIDATE_BOOL),
        'correct_comments' => filter_var(getenv('GROQ_CORRECT_COMMENTS') ?: 'true', FILTER_VALIDATE_BOOL),
        'correct_attempts' => 3,
        'correct_timeout' => 6,
    ],
    'feriados' => [
        'api_url' => getenv('FERIADOS_API_URL') ?: 'https://api.argentinadatos.com/v1/feriados/%d',
        'cache_ttl' => 30 * 86400,
        'timeout' => 6,
    ],
    'export' => [
        'default_format' => 'xlsx',
    ],
];
