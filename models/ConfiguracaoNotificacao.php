<?php
/**
 * Model para Configurações de Notificações Automáticas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class ConfiguracaoNotificacao
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca uma configuração por tipo
     * 
     * @param string $tipo Tipo da notificação
     * @return array|false
     */
    public function buscarPorTipo(string $tipo): array|false
    {
        try {
            $sql = "SELECT * FROM configuracoes_notificacoes WHERE tipo = :tipo";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['tipo' => $tipo]);
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $resultado ?: false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar configuração de notificação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista todas as configurações
     * 
     * @param bool|null $apenasAtivas Se true, retorna apenas configurações ativas
     * @return array
     */
    public function listarTodas(?bool $apenasAtivas = null): array
    {
        try {
            $sql = "SELECT * FROM configuracoes_notificacoes";
            $params = [];
            
            if ($apenasAtivas === true) {
                $sql .= " WHERE ativo = 1";
            }
            
            $sql .= " ORDER BY tipo";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL ao listar configurações de notificações: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Atualiza uma configuração
     * 
     * @param string $tipo Tipo da notificação
     * @param array $dados Dados para atualizar
     * @return bool
     */
    public function atualizar(string $tipo, array $dados): bool
    {
        try {
            $campos = [];
            $params = ['tipo' => $tipo];

            if (isset($dados['prazo_dias'])) {
                $campos[] = 'prazo_dias = :prazo_dias';
                $params['prazo_dias'] = (int)$dados['prazo_dias'];
            }
            
            if (isset($dados['ativo'])) {
                $campos[] = 'ativo = :ativo';
                $params['ativo'] = (int)$dados['ativo'];
            }
            
            if (isset($dados['nome'])) {
                $campos[] = 'nome = :nome';
                $params['nome'] = trim($dados['nome']);
            }
            
            if (isset($dados['descricao'])) {
                $campos[] = 'descricao = :descricao';
                $params['descricao'] = trim($dados['descricao']);
            }

            if (empty($campos)) {
                return false;
            }

            $sql = "UPDATE configuracoes_notificacoes SET " . implode(', ', $campos) . " WHERE tipo = :tipo";
            $stmt = $this->pdo->prepare($sql);
            
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar configuração de notificação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cria uma nova configuração
     * 
     * @param array $dados Dados da configuração
     * @return int|false ID da configuração criada ou false em caso de erro
     */
    public function criar(array $dados): int|false
    {
        try {
            $sql = "INSERT INTO configuracoes_notificacoes (tipo, nome, prazo_dias, ativo, descricao) 
                    VALUES (:tipo, :nome, :prazo_dias, :ativo, :descricao)";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'tipo' => trim($dados['tipo']),
                'nome' => trim($dados['nome']),
                'prazo_dias' => isset($dados['prazo_dias']) ? (int)$dados['prazo_dias'] : 0,
                'ativo' => isset($dados['ativo']) ? (int)$dados['ativo'] : 1,
                'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }

            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar configuração de notificação: ' . $e->getMessage());
            return false;
        }
    }
}

