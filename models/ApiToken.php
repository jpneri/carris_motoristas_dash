<?php
/**
 * Model para Tokens de API
 * Compatível com PHP 5.6
 */

require_once __DIR__ . '/../config/database.php';

class ApiToken
{
    private $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria uma tabela para armazenar tokens (refresh tokens)
     */
    public function criarTabelaSeNaoExiste()
    {
        $sql = "CREATE TABLE IF NOT EXISTS api_tokens (
            id INT PRIMARY KEY AUTO_INCREMENT,
            usuario_id INT NOT NULL,
            usuario_tipo ENUM('funcionario', 'cliente') NOT NULL,
            token_hash VARCHAR(255) NOT NULL UNIQUE,
            expires_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_used_at TIMESTAMP NULL,
            revoked_at TIMESTAMP NULL,
            INDEX idx_usuario (usuario_id, usuario_tipo),
            INDEX idx_token_hash (token_hash),
            INDEX idx_expires_at (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        try {
            $this->pdo->exec($sql);
            return true;
        } catch (PDOException $e) {
            error_log('Erro ao criar tabela api_tokens: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Salva um refresh token
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @param string $tokenHash
     * @param DateTime $expiresAt
     * @return bool
     */
    public function salvarRefreshToken($usuarioId, $usuarioTipo, $tokenHash, $expiresAt)
    {
        try {
            $sql = "INSERT INTO api_tokens (usuario_id, usuario_tipo, token_hash, expires_at) 
                    VALUES (:usuario_id, :usuario_tipo, :token_hash, :expires_at)";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt->format('Y-m-d H:i:s')
            ));
        } catch (PDOException $e) {
            error_log('Erro ao salvar refresh token: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca um refresh token válido
     * 
     * @param string $tokenHash
     * @return array|false
     */
    public function buscarRefreshToken($tokenHash)
    {
        $sql = "SELECT * FROM api_tokens 
                WHERE token_hash = :token_hash 
                AND revoked_at IS NULL 
                AND expires_at > NOW()";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array('token_hash' => $tokenHash));
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result !== false ? $result : false;
    }

    /**
     * Revoga um refresh token
     * 
     * @param string $tokenHash
     * @return bool
     */
    public function revogarToken($tokenHash)
    {
        $sql = "UPDATE api_tokens SET revoked_at = NOW() 
                WHERE token_hash = :token_hash";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(array('token_hash' => $tokenHash));
        } catch (PDOException $e) {
            error_log('Erro ao revogar token: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Revoga todos os tokens de um usuário
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @return bool
     */
    public function revogarTodosTokens($usuarioId, $usuarioTipo)
    {
        $sql = "UPDATE api_tokens SET revoked_at = NOW() 
                WHERE usuario_id = :usuario_id 
                AND usuario_tipo = :usuario_tipo 
                AND revoked_at IS NULL";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo
            ));
        } catch (PDOException $e) {
            error_log('Erro ao revogar todos os tokens: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza o last_used_at de um token
     * 
     * @param string $tokenHash
     * @return bool
     */
    public function atualizarUltimoUso($tokenHash)
    {
        $sql = "UPDATE api_tokens SET last_used_at = NOW() 
                WHERE token_hash = :token_hash";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(array('token_hash' => $tokenHash));
        } catch (PDOException $e) {
            error_log('Erro ao atualizar último uso: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Limpa tokens expirados
     * 
     * @return int Número de tokens removidos
     */
    public function limparTokensExpirados()
    {
        $sql = "DELETE FROM api_tokens WHERE expires_at < NOW()";
        try {
            return $this->pdo->exec($sql);
        } catch (PDOException $e) {
            error_log('Erro ao limpar tokens expirados: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Cria a tabela de blacklist de access tokens se não existir
     */
    public function criarTabelaBlacklistSeNaoExiste()
    {
        $sql = "CREATE TABLE IF NOT EXISTS api_access_tokens_blacklist (
            id INT PRIMARY KEY AUTO_INCREMENT,
            token_hash VARCHAR(255) NOT NULL UNIQUE,
            usuario_id INT NOT NULL,
            usuario_tipo ENUM('funcionario', 'cliente') NOT NULL,
            expires_at TIMESTAMP NOT NULL,
            revoked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_token_hash (token_hash),
            INDEX idx_usuario (usuario_id, usuario_tipo),
            INDEX idx_expires_at (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        try {
            $this->pdo->exec($sql);
            return true;
        } catch (PDOException $e) {
            error_log('Erro ao criar tabela api_access_tokens_blacklist: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona um access token à blacklist
     * 
     * @param string $tokenHash Hash do access token
     * @param int $usuarioId ID do usuário
     * @param string $usuarioTipo Tipo do usuário
     * @param DateTime $expiresAt Data de expiração do token
     * @return bool
     */
    public function adicionarAccessTokenBlacklist($tokenHash, $usuarioId, $usuarioTipo, $expiresAt)
    {
        try {
            $this->criarTabelaBlacklistSeNaoExiste();
            
            $sql = "INSERT INTO api_access_tokens_blacklist (token_hash, usuario_id, usuario_tipo, expires_at) 
                    VALUES (:token_hash, :usuario_id, :usuario_tipo, :expires_at)
                    ON DUPLICATE KEY UPDATE revoked_at = NOW()";
            
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute(array(
                'token_hash' => $tokenHash,
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo,
                'expires_at' => $expiresAt->format('Y-m-d H:i:s')
            ));
            
            if ($resultado === false) {
                $errorInfo = $stmt->errorInfo();
                error_log('Erro ao executar INSERT na blacklist: ' . print_r($errorInfo, true));
            } else {
                error_log('Token adicionado à blacklist com sucesso. Hash: ' . substr($tokenHash, 0, 20) . '...');
            }
            
            return $resultado;
        } catch (PDOException $e) {
            error_log('Erro ao adicionar token à blacklist: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            return false;
        }
    }

    /**
     * Verifica se um access token está na blacklist
     * 
     * @param string $tokenHash Hash do access token
     * @return bool
     */
    public function isAccessTokenBlacklisted($tokenHash)
    {
        try {
            $this->criarTabelaBlacklistSeNaoExiste();
            
            // Verificar se o token está na blacklist (não importa se expirou ou não)
            // Se está na blacklist, foi revogado e não deve ser usado
            $sql = "SELECT id FROM api_access_tokens_blacklist 
                    WHERE token_hash = :token_hash";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array('token_hash' => $tokenHash));
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $isBlacklisted = $result !== false;
            
            if ($isBlacklisted) {
                error_log('Token encontrado na blacklist. Hash: ' . substr($tokenHash, 0, 20) . '...');
            }
            
            return $isBlacklisted;
        } catch (PDOException $e) {
            error_log('Erro ao verificar blacklist: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona todos os access tokens de um usuário à blacklist
     * (revoga todos os tokens do usuário)
     * 
     * @param int $usuarioId ID do usuário
     * @param string $usuarioTipo Tipo do usuário
     * @return bool
     */
    public function revogarTodosAccessTokens($usuarioId, $usuarioTipo)
    {
        // Primeiro, revogar todos os refresh tokens
        $this->revogarTodosTokens($usuarioId, $usuarioTipo);
        
        // Nota: Não podemos adicionar todos os access tokens à blacklist porque
        // não os armazenamos. Mas ao revogar os refresh tokens, novos access tokens
        // não poderão ser gerados. Os access tokens existentes continuarão válidos
        // até expirarem, mas não poderão ser renovados.
        
        return true;
    }

    /**
     * Limpa tokens expirados da blacklist
     * 
     * @return int Número de tokens removidos
     */
    public function limparBlacklistExpirados()
    {
        $sql = "DELETE FROM api_access_tokens_blacklist WHERE expires_at < NOW()";
        try {
            return $this->pdo->exec($sql);
        } catch (PDOException $e) {
            error_log('Erro ao limpar blacklist expirados: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Cria a tabela de access tokens se não existir
     */
    public function criarTabelaAccessTokensSeNaoExiste()
    {
        $sql = "CREATE TABLE IF NOT EXISTS api_access_tokens (
            id INT PRIMARY KEY AUTO_INCREMENT,
            usuario_id INT NOT NULL,
            usuario_tipo ENUM('funcionario', 'cliente') NOT NULL,
            token_hash VARCHAR(255) NOT NULL UNIQUE,
            token_jwt TEXT NOT NULL,
            expires_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_used_at TIMESTAMP NULL,
            INDEX idx_usuario (usuario_id, usuario_tipo),
            INDEX idx_token_hash (token_hash),
            INDEX idx_expires_at (expires_at),
            UNIQUE KEY unique_usuario_token (usuario_id, usuario_tipo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        try {
            $this->pdo->exec($sql);
            return true;
        } catch (PDOException $e) {
            error_log('Erro ao criar tabela api_access_tokens: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca um access token válido para um usuário
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @return array|false Array com token_jwt e dados, ou false se não encontrado
     */
    public function buscarAccessTokenValido($usuarioId, $usuarioTipo)
    {
        try {
            $this->criarTabelaAccessTokensSeNaoExiste();
            
            $sql = "SELECT token_jwt, token_hash, expires_at 
                    FROM api_access_tokens 
                    WHERE usuario_id = :usuario_id 
                    AND usuario_tipo = :usuario_tipo 
                    AND expires_at > NOW()
                    ORDER BY created_at DESC
                    LIMIT 1";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo
            ));
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result !== false && !empty($result['token_jwt'])) {
                // Verificar se o token não está na blacklist
                $tokenHash = $result['token_hash'];
                
                // Se o token está na blacklist, remover da tabela de tokens ativos e retornar false
                if ($this->isAccessTokenBlacklisted($tokenHash)) {
                    error_log('Token encontrado na tabela mas está na blacklist. Removendo da tabela de tokens ativos. Usuário ID: ' . $usuarioId);
                    // Remover da tabela de tokens ativos
                    $this->removerAccessToken($usuarioId, $usuarioTipo);
                    return false;
                }
                
                // Token válido e não está na blacklist
                // Atualizar last_used_at (mas não remover o token)
                $this->atualizarUltimoUsoAccessToken($tokenHash);
                error_log('Token válido encontrado e retornado para usuário ID: ' . $usuarioId . ', Tipo: ' . $usuarioTipo . ', Hash: ' . substr($tokenHash, 0, 20) . '...');
                return $result;
            }
            
            error_log('Nenhum token válido encontrado para usuário ID: ' . $usuarioId . ', Tipo: ' . $usuarioTipo);
            return false;
        } catch (PDOException $e) {
            error_log('Erro ao buscar access token válido: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Salva ou atualiza um access token para um usuário
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @param string $tokenJwt Token JWT completo
     * @param string $tokenHash Hash do token
     * @param DateTime $expiresAt Data de expiração
     * @return bool
     */
    public function salvarAccessToken($usuarioId, $usuarioTipo, $tokenJwt, $tokenHash, $expiresAt)
    {
        try {
            $this->criarTabelaAccessTokensSeNaoExiste();
            
            // Verificar diretamente na tabela se já existe um token válido (sem chamar buscarAccessTokenValido para evitar recursão)
            $sqlCheck = "SELECT token_hash FROM api_access_tokens 
                         WHERE usuario_id = :usuario_id 
                         AND usuario_tipo = :usuario_tipo 
                         AND expires_at > NOW()
                         LIMIT 1";
            
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo
            ));
            
            $tokenExistente = $stmtCheck->fetch(PDO::FETCH_ASSOC);
            
            if ($tokenExistente !== false) {
                // Verificar se o token existente não está na blacklist
                if (!$this->isAccessTokenBlacklisted($tokenExistente['token_hash'])) {
                    error_log('Tentativa de salvar novo token, mas já existe um token válido para usuário ID: ' . $usuarioId . ', Hash: ' . substr($tokenExistente['token_hash'], 0, 20) . '...');
                    return false; // Não salvar novo token se já existe um válido
                } else {
                    // Token está na blacklist, remover da tabela para permitir criar novo
                    error_log('Token existente está na blacklist, removendo para permitir criar novo. Usuário ID: ' . $usuarioId);
                    $this->removerAccessToken($usuarioId, $usuarioTipo);
                }
            }
            
            // Só salvar se não existe token válido ou se o existente está na blacklist
            $sql = "INSERT INTO api_access_tokens (usuario_id, usuario_tipo, token_hash, token_jwt, expires_at) 
                    VALUES (:usuario_id, :usuario_tipo, :token_hash, :token_jwt, :expires_at)
                    ON DUPLICATE KEY UPDATE 
                        token_hash = VALUES(token_hash),
                        token_jwt = VALUES(token_jwt),
                        expires_at = VALUES(expires_at),
                        created_at = NOW(),
                        last_used_at = NULL";
            
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo,
                'token_hash' => $tokenHash,
                'token_jwt' => $tokenJwt,
                'expires_at' => $expiresAt->format('Y-m-d H:i:s')
            ));
            
            if ($resultado) {
                error_log('Novo token salvo com sucesso para usuário ID: ' . $usuarioId);
            } else {
                error_log('Falha ao salvar token para usuário ID: ' . $usuarioId);
            }
            
            return $resultado;
        } catch (PDOException $e) {
            error_log('Erro ao salvar access token: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove um access token (quando invalidado)
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @return bool
     */
    public function removerAccessToken($usuarioId, $usuarioTipo)
    {
        try {
            $sql = "DELETE FROM api_access_tokens 
                    WHERE usuario_id = :usuario_id 
                    AND usuario_tipo = :usuario_tipo";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo
            ));
        } catch (PDOException $e) {
            error_log('Erro ao remover access token: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza o last_used_at de um access token
     * 
     * @param string $tokenHash
     * @return bool
     */
    public function atualizarUltimoUsoAccessToken($tokenHash)
    {
        try {
            $sql = "UPDATE api_access_tokens SET last_used_at = NOW() 
                    WHERE token_hash = :token_hash";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(array('token_hash' => $tokenHash));
        } catch (PDOException $e) {
            error_log('Erro ao atualizar último uso do access token: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Verifica se um access token está na tabela de tokens ativos
     * 
     * @param string $tokenHash Hash do access token
     * @return bool
     */
    public function isAccessTokenAtivo($tokenHash)
    {
        try {
            $this->criarTabelaAccessTokensSeNaoExiste();
            
            $sql = "SELECT id FROM api_access_tokens 
                    WHERE token_hash = :token_hash 
                    AND expires_at > NOW()";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array('token_hash' => $tokenHash));
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result !== false;
        } catch (PDOException $e) {
            error_log('Erro ao verificar se token está ativo: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca token por usuário (método simples sem verificações complexas)
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @return array|false
     */
    public function buscarTokenPorUsuario($usuarioId, $usuarioTipo)
    {
        try {
            $this->criarTabelaAccessTokensSeNaoExiste();
            
            $sql = "SELECT token_jwt, token_hash, expires_at 
                    FROM api_access_tokens 
                    WHERE usuario_id = :usuario_id 
                    AND usuario_tipo = :usuario_tipo 
                    AND expires_at > NOW()
                    LIMIT 1";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo
            ));
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result !== false ? $result : false;
        } catch (PDOException $e) {
            error_log('Erro ao buscar token por usuário: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Insere um novo access token (apenas INSERT, sem UPDATE)
     * 
     * @param int $usuarioId
     * @param string $usuarioTipo
     * @param string $tokenJwt
     * @param string $tokenHash
     * @param DateTime $expiresAt
     * @return bool
     */
    public function inserirAccessToken($usuarioId, $usuarioTipo, $tokenJwt, $tokenHash, $expiresAt)
    {
        try {
            $this->criarTabelaAccessTokensSeNaoExiste();
            
            // Verificar se já existe antes de inserir
            $existe = $this->buscarTokenPorUsuario($usuarioId, $usuarioTipo);
            if ($existe !== false) {
                error_log('Tentativa de inserir token, mas já existe um para usuário ID: ' . $usuarioId);
                return false;
            }
            
            $sql = "INSERT INTO api_access_tokens (usuario_id, usuario_tipo, token_hash, token_jwt, expires_at) 
                    VALUES (:usuario_id, :usuario_tipo, :token_hash, :token_jwt, :expires_at)";
            
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute(array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo,
                'token_hash' => $tokenHash,
                'token_jwt' => $tokenJwt,
                'expires_at' => $expiresAt->format('Y-m-d H:i:s')
            ));
            
            if ($resultado) {
                error_log('Token inserido com sucesso para usuário ID: ' . $usuarioId);
            }
            
            return $resultado;
        } catch (PDOException $e) {
            // Se der erro de duplicata, significa que outra requisição criou primeiro
            if ($e->getCode() == 23000) { // Duplicate entry
                error_log('Token já existe (criado por outra requisição) para usuário ID: ' . $usuarioId);
                return false;
            }
            error_log('Erro ao inserir access token: ' . $e->getMessage());
            return false;
        }
    }
}

