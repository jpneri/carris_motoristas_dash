<?php
/**
 * Configuração de Conexão com Banco de Dados
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/env.php';

// Configurações do banco de dados (lidas do ambiente — ver .env.example)
define('DB_HOST', (string) app_env('DB_HOST', ''));
define('DB_NAME', (string) app_env('DB_NAME', ''));
define('DB_USER', (string) app_env('DB_USER', ''));
// Aceita DB_PASSWORD (nome documentado) e, por compatibilidade, DB_PASS.
define('DB_PASS', (string) app_env('DB_PASSWORD', (string) app_env('DB_PASS', '')));
define('DB_CHARSET', (string) app_env('DB_CHARSET', 'utf8mb4'));

/**
 * Retorna uma instância PDO de conexão com o banco de dados
 * 
 * @return PDO
 * @throws PDOException
 */
function getDatabase(): PDO
{
    static $pdo = null;
    
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );
        
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ];
        
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Erro de conexão com banco de dados: ' . $e->getMessage());
            throw new PDOException('Erro ao conectar com o banco de dados. Tente novamente mais tarde.');
        }
    }
    
    return $pdo;
}
