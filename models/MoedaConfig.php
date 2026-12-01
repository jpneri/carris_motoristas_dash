<?php
/**
 * Model para Configurações de Moedas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class MoedaConfig
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca configuração de uma moeda por tipo
     * 
     * @param string $tipo 'ouro' ou 'prata'
     * @return array|null
     */
    public function buscarPorTipo(string $tipo): ?array
    {
        try {
            $sql = "SELECT * FROM moedas_config WHERE tipo = :tipo LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':tipo' => $tipo]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result : null;
        } catch (PDOException $e) {
            error_log('Erro ao buscar configuração de moeda: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Busca todas as configurações de moedas
     * 
     * @return array
     */
    public function buscarTodas(): array
    {
        try {
            $sql = "SELECT * FROM moedas_config ORDER BY tipo ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro ao buscar configurações de moedas: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Atualiza configuração de uma moeda
     * 
     * @param string $tipo 'ouro' ou 'prata'
     * @param array $dados ['nome', 'expira_em', 'cor_base', 'icone']
     * @return bool
     */
    public function atualizar(string $tipo, array $dados): bool
    {
        try {
            $campos = [];
            $params = [':tipo' => $tipo];

            if (isset($dados['nome'])) {
                $campos[] = 'nome = :nome';
                $params[':nome'] = trim($dados['nome']);
            }

            if (isset($dados['expira_em'])) {
                $campos[] = 'expira_em = :expira_em';
                $params[':expira_em'] = (int)$dados['expira_em'];
            }

            if (isset($dados['cor_base'])) {
                $campos[] = 'cor_base = :cor_base';
                $params[':cor_base'] = trim($dados['cor_base']);
            }

            if (isset($dados['icone'])) {
                $campos[] = 'icone = :icone';
                $params[':icone'] = !empty($dados['icone']) ? trim($dados['icone']) : null;
            }

            if (empty($campos)) {
                return false;
            }

            $campos[] = 'updated_at = NOW()';
            $sql = "UPDATE moedas_config SET " . implode(', ', $campos) . " WHERE tipo = :tipo";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro ao atualizar configuração de moeda: ' . $e->getMessage());
            return false;
        }
    }
}
