<?php
/**
 * Configuração JWT
 * Compatível com PHP 5.6
 */

require_once __DIR__ . '/env.php';

return array(
    // Chave secreta JWT — defina JWT_SECRET no ambiente (.env no servidor)
    'secret' => (string) app_env('JWT_SECRET', ''),
    'algorithm' => (string) app_env('JWT_ALGORITHM', 'HS256'),
    // 10 anos em segundos (mesmo comportamento atual; ajuste via JWT_EXPIRATION)
    'expiration' => (int) app_env('JWT_EXPIRATION', 315360000),
    'refresh_expiration' => (int) app_env('JWT_REFRESH_EXPIRATION', 315360000),
);

