<?php
/**
 * Model para Regras de Ganho de XP
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class XpGainRule
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca todas as regras de XP
     * 
     * @return array
     */
    public function buscarTodas()
    {
        try {
            $sql = "SELECT * FROM xp_gain_rules ORDER BY id ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro ao buscar regras de XP: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca uma regra de XP por ID
     * 
     * @param int $id
     * @return array|null
     */
    public function buscarPorId($id)
    {
        try {
            $sql = "SELECT * FROM xp_gain_rules WHERE id = :id LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result : null;
        } catch (PDOException $e) {
            error_log('Erro ao buscar regra de XP por ID: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Busca o valor de XP de uma atividade pelo nome
     * 
     * @param string $activityName Nome da atividade (ex: "Envio de Feedback")
     * @return int Valor de XP ou 0 se não encontrado
     */
    public function buscarXpPorAtividade($activityName)
    {
        try {
            $sql = "SELECT xp_amount FROM xp_gain_rules WHERE activity_name = :activity_name LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':activity_name' => $activityName]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? (int)$result['xp_amount'] : 0;
        } catch (PDOException $e) {
            error_log('Erro ao buscar XP por atividade: ' . $e->getMessage());
            return 0;
        }
    }


    /**
     * Atualiza o valor de XP de uma regra
     * 
     * @param int $id
     * @param int $xpAmount
     * @return bool
     */
    public function atualizarXp($id, $xpAmount)
    {
        try {
            $sql = "UPDATE xp_gain_rules SET xp_amount = :xp_amount, updated_at = NOW() WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                ':id' => $id,
                ':xp_amount' => $xpAmount
            ]);
        } catch (PDOException $e) {
            error_log('Erro ao atualizar regra de XP: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza múltiplas regras de XP de uma vez
     * 
     * @param array $regras Array com ['id' => xp_amount]
     * @return bool
     */
    public function atualizarMultiplas($regras)
    {
        try {
            $this->pdo->beginTransaction();
            
            foreach ($regras as $id => $xpAmount) {
                $id = (int)$id;
                $xpAmount = (int)$xpAmount;
                
                // Validar ID e XP amount
                if ($id <= 0) {
                    error_log("ID inválido para atualização: {$id}");
                    continue;
                }
                
                $sql = "UPDATE xp_gain_rules SET xp_amount = :xp_amount, updated_at = NOW() WHERE id = :id";
                $stmt = $this->pdo->prepare($sql);
                $resultado = $stmt->execute([
                    ':id' => $id,
                    ':xp_amount' => $xpAmount
                ]);
                
                if (!$resultado) {
                    error_log("Erro ao executar UPDATE para ID {$id}");
                    throw new PDOException("Falha ao atualizar regra ID {$id}");
                }
                
                error_log("Regra de XP atualizada: ID {$id} = {$xpAmount} XP");
            }
            
            $this->pdo->commit();
            error_log("Todas as regras de XP foram atualizadas com sucesso");
            return true;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            error_log('Erro ao atualizar múltiplas regras de XP: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            return false;
        }
    }

    /**
     * Cria uma nova regra de XP
     * 
     * @param array $dados
     * @return int|false ID da regra criada ou false em caso de erro
     */
    public function criar($dados)
    {
        try {
            $sql = "INSERT INTO xp_gain_rules (activity_name, xp_amount) 
                    VALUES (:activity_name, :xp_amount)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':activity_name' => $dados['activity_name'],
                ':xp_amount' => $dados['xp_amount']
            ]);
            return $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro ao criar regra de XP: ' . $e->getMessage());
            return false;
        }
    }
}
