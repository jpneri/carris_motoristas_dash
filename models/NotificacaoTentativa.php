<?php
/**
 * Model para Tentativas de envio (auditoria por canal)
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class NotificacaoTentativa
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Registra uma tentativa de envio para um canal
     *
     * @param array $dados [canal_id, tentativa_n, codigo_resposta?, corpo_resposta?, erro?, proxima_em?, respondido_em?]
     * @return int|false
     */
    public function registrar(array $dados): int|false
    {
        try {
            $sql = "INSERT INTO notificacao_tentativas (
                        canal_id, tentativa_n, codigo_resposta, corpo_resposta, erro,
                        proxima_em, respondido_em
                    ) VALUES (
                        :canal_id, :tentativa_n, :codigo_resposta, :corpo_resposta, :erro,
                        :proxima_em, :respondido_em
                    )";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'canal_id' => (int)$dados['canal_id'],
                'tentativa_n' => (int)$dados['tentativa_n'],
                'codigo_resposta' => isset($dados['codigo_resposta']) ? mb_substr((string)$dados['codigo_resposta'], 0, 40) : null,
                'corpo_resposta' => isset($dados['corpo_resposta']) ? mb_substr((string)$dados['corpo_resposta'], 0, 65000) : null,
                'erro' => isset($dados['erro']) ? mb_substr((string)$dados['erro'], 0, 65000) : null,
                'proxima_em' => $dados['proxima_em'] ?? null,
                'respondido_em' => $dados['respondido_em'] ?? date('Y-m-d H:i:s'),
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTentativa::registrar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista tentativas de um canal
     */
    public function listarPorCanal(int $canalId): array
    {
        try {
            $sql = "SELECT * FROM notificacao_tentativas
                    WHERE canal_id = :id
                    ORDER BY tentativa_n ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $canalId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTentativa::listarPorCanal: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Lista tentativas de todos os canais de um dispatch
     */
    public function listarPorDispatch(int $dispatchId): array
    {
        try {
            $sql = "SELECT t.*
                    FROM notificacao_tentativas t
                    INNER JOIN notificacao_canais c ON c.id = t.canal_id
                    WHERE c.dispatch_id = :dispatch_id
                    ORDER BY t.canal_id ASC, t.tentativa_n ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['dispatch_id' => $dispatchId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTentativa::listarPorDispatch: ' . $e->getMessage());
            return [];
        }
    }
}
