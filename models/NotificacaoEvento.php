<?php
/**
 * Model para Eventos de Notificacao (motor multi-canal)
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class NotificacaoEvento
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria um novo evento de notificacao
     *
     * @param array $dados [evento, entidade_tipo?, entidade_id?, ator_id?, operador_id?, payload?, dedup_key?, correlacao_id?, ocorrido_em?]
     * @return int|false ID do evento ou false em erro
     */
    public function criar(array $dados): int|false
    {
        try {
            $payloadJson = null;
            if (isset($dados['payload']) && is_array($dados['payload'])) {
                $payloadJson = json_encode($dados['payload'], JSON_UNESCAPED_UNICODE);
            }

            $sql = "INSERT INTO notificacao_eventos (
                        evento, entidade_tipo, entidade_id, ator_id, operador_id,
                        payload_json, dedup_key, correlacao_id, ocorrido_em
                    ) VALUES (
                        :evento, :entidade_tipo, :entidade_id, :ator_id, :operador_id,
                        :payload_json, :dedup_key, :correlacao_id,
                        COALESCE(:ocorrido_em, NOW())
                    )";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'evento' => trim($dados['evento']),
                'entidade_tipo' => isset($dados['entidade_tipo']) ? trim($dados['entidade_tipo']) : null,
                'entidade_id' => isset($dados['entidade_id']) ? (int)$dados['entidade_id'] : null,
                'ator_id' => isset($dados['ator_id']) ? (int)$dados['ator_id'] : null,
                'operador_id' => isset($dados['operador_id']) ? (int)$dados['operador_id'] : null,
                'payload_json' => $payloadJson,
                'dedup_key' => isset($dados['dedup_key']) ? trim($dados['dedup_key']) : null,
                'correlacao_id' => isset($dados['correlacao_id']) ? trim($dados['correlacao_id']) : null,
                'ocorrido_em' => $dados['ocorrido_em'] ?? null,
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoEvento::criar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca um evento pelo ID
     *
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        try {
            $sql = "SELECT * FROM notificacao_eventos WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return false;
            }
            if (!empty($row['payload_json'])) {
                $row['payload'] = json_decode($row['payload_json'], true);
            } else {
                $row['payload'] = null;
            }
            return $row;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoEvento::buscarPorId: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Verifica se ja existe um evento com a mesma dedup_key dentro de uma janela
     *
     * @param string $dedupKey
     * @param int $janelaMinutos
     * @return bool
     */
    public function existeDedup(string $dedupKey, int $janelaMinutos = 60 * 24): bool
    {
        try {
            $sql = "SELECT 1 FROM notificacao_eventos
                    WHERE dedup_key = :dedup_key
                      AND ocorrido_em >= DATE_SUB(NOW(), INTERVAL :minutos MINUTE)
                    LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':dedup_key', $dedupKey);
            $stmt->bindValue(':minutos', $janelaMinutos, PDO::PARAM_INT);
            $stmt->execute();
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoEvento::existeDedup: ' . $e->getMessage());
            return false;
        }
    }
}
