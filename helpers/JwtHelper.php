<?php
/**
 * Helper para manipulação de JWT
 * Compatível com PHP 5.6
 */

require_once __DIR__ . '/../config/jwt.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Firebase\JWT\JWT;

class JwtHelper
{
    private static $config = null;

    /**
     * Inicializa a configuração
     */
    public static function init()
    {
        if (self::$config === null) {
            self::$config = require __DIR__ . '/../config/jwt.php';
        }
    }

    /**
     * Gera um token JWT
     * 
     * @param array $payload Dados do payload
     * @param int|null $expiration Tempo de expiração em segundos (null usa o padrão)
     * @return string Token JWT
     */
    public static function gerarToken($payload, $expiration = null)
    {
        self::init();
        
        if ($expiration === null) {
            $expiration = self::$config['expiration'];
        }
        
        $issuedAt = time();
        $expire = $issuedAt + $expiration;

        $token = array(
            'iat' => $issuedAt,
            'exp' => $expire,
            'data' => $payload
        );

        return JWT::encode($token, self::$config['secret'], self::$config['algorithm']);
    }

    /**
     * Valida e decodifica um token JWT
     * 
     * @param string $token Token JWT
     * @return array|false Array com dados do payload ou false se inválido
     */
    public static function validarToken($token)
    {
        self::init();
        
        try {
            // Versão 5.5 do firebase/php-jwt usa a chave diretamente como string
            $decoded = JWT::decode($token, self::$config['secret'], array(self::$config['algorithm']));
            return (array) $decoded->data;
        } catch (Exception $e) {
            error_log('Erro ao validar token JWT: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Gera um refresh token (string aleatória)
     * 
     * @return string Refresh token
     */
    public static function gerarRefreshToken()
    {
        // PHP 5.6 não tem random_bytes, usar openssl_random_pseudo_bytes
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes(32));
        } else {
            $bytes = '';
            if (function_exists('openssl_random_pseudo_bytes')) {
                $bytes = openssl_random_pseudo_bytes(32);
            } else {
                // Fallback menos seguro para PHP muito antigo
                $bytes = '';
                for ($i = 0; $i < 32; $i++) {
                    $bytes .= chr(mt_rand(0, 255));
                }
            }
            return bin2hex($bytes);
        }
    }

    /**
     * Hash do refresh token para armazenamento
     * 
     * @param string $token Refresh token
     * @return string Hash SHA256 do token
     */
    public static function hashRefreshToken($token)
    {
        return hash('sha256', $token);
    }

    /**
     * Hash do access token para armazenamento na blacklist
     * 
     * @param string $token Access token JWT
     * @return string Hash SHA256 do token
     */
    public static function hashAccessToken($token)
    {
        return hash('sha256', $token);
    }

    /**
     * Extrai a data de expiração de um token JWT sem validar
     * 
     * @param string $token Token JWT
     * @return int|false Timestamp de expiração ou false se inválido
     */
    public static function extrairExpiracao($token)
    {
        try {
            $parts = explode('.', $token);
            if (count($parts) !== 3) {
                error_log('Erro: Token não tem 3 partes');
                return false;
            }
            
            $decoded = base64_decode(str_replace(array('-', '_'), array('+', '/'), $parts[1]), true);
            if ($decoded === false) {
                error_log('Erro: Falha ao decodificar base64 do token');
                return false;
            }
            
            $payload = json_decode($decoded, true);
            if ($payload === null) {
                error_log('Erro: Falha ao decodificar JSON do payload');
                return false;
            }
            
            if (isset($payload['exp'])) {
                return (int)$payload['exp'];
            }
            
            error_log('Erro: Campo exp não encontrado no payload');
            return false;
        } catch (Exception $e) {
            error_log('Erro ao extrair expiração do token: ' . $e->getMessage());
            return false;
        }
    }
}

// Inicializar na primeira carga
JwtHelper::init();

