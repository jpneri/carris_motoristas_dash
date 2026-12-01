<?php
/**
 * Model para Canais (fila persistente) do motor de notificacoes
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class NotificacaoCanal
{
    private PDO $pdo;

    public const CANAIS_VALIDOS = ['in_app', 'inbox', 'push', 'email'];
    public const STATUS_VALIDOS = ['pendente', 'enviando', 'enviado', 'entregue', 'falho', 'ignorado'];

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria um canal de envio para um dispatch
     *
     * @param array $dados [dispatch_id, canal, template_chave?, assunto_render?, corpo_render?,
     *                      cta_url?, payload_extra?, status?, agendado_para?, max_tentativas?]
     * @return int|false
     */
    public function criar(array $dados): int|false
    {
        try {
            $canal = trim($dados['canal']);
            if (!in_array($canal, self::CANAIS_VALIDOS, true)) {
                error_log('Canal invalido em NotificacaoCanal::criar: ' . $canal);
                return false;
            }

            $payloadExtraJson = null;
            if (isset($dados['payload_extra']) && is_array($dados['payload_extra'])) {
                $payloadExtraJson = json_encode($dados['payload_extra'], JSON_UNESCAPED_UNICODE);
            }

            $sql = "INSERT INTO notificacao_canais (
                        dispatch_id, canal, template_chave, assunto_render, corpo_render,
                        cta_url, payload_extra_json, status, agendado_para, max_tentativas
                    ) VALUES (
                        :dispatch_id, :canal, :template_chave, :assunto_render, :corpo_render,
                        :cta_url, :payload_extra_json, :status, :agendado_para, :max_tentativas
                    )";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'dispatch_id' => (int)$dados['dispatch_id'],
                'canal' => $canal,
                'template_chave' => isset($dados['template_chave']) ? trim($dados['template_chave']) : null,
                'assunto_render' => isset($dados['assunto_render']) ? mb_substr(trim($dados['assunto_render']), 0, 255) : null,
                'corpo_render' => $dados['corpo_render'] ?? null,
                'cta_url' => isset($dados['cta_url']) ? trim($dados['cta_url']) : null,
                'payload_extra_json' => $payloadExtraJson,
                'status' => isset($dados['status']) ? trim($dados['status']) : 'pendente',
                'agendado_para' => $dados['agendado_para'] ?? null,
                'max_tentativas' => isset($dados['max_tentativas']) ? (int)$dados['max_tentativas'] : 5,
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::criar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca o proximo lote de canais pendentes para o worker processar
     *
     * @param int $limite
     * @return array<int, array<string, mixed>>
     */
    public function proximosPendentes(int $limite = 50): array
    {
        try {
            $sql = "SELECT c.*, d.destinatario_usuario_id, d.destinatario_email_snapshot, d.prioridade,
                           d.requer_acao, e.evento, e.payload_json, e.entidade_tipo, e.entidade_id,
                           e.operador_id, e.ator_id
                    FROM notificacao_canais c
                    INNER JOIN notificacao_dispatches d ON d.id = c.dispatch_id
                    INNER JOIN notificacao_eventos e ON e.id = d.evento_id
                    WHERE c.status = 'pendente'
                      AND (c.agendado_para IS NULL OR c.agendado_para <= NOW())
                      AND (d.expira_em IS NULL OR d.expira_em > NOW())
                    ORDER BY
                        CASE d.prioridade WHEN 'alta' THEN 1 WHEN 'media' THEN 2 WHEN 'baixa' THEN 3 END ASC,
                        c.criado_em ASC
                    LIMIT :limit";
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':limit', $limite, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::proximosPendentes: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Tenta marcar como 'enviando' (lock otimista). Retorna true se conseguiu.
     */
    public function marcarEnviando(int $id): bool
    {
        try {
            $sql = "UPDATE notificacao_canais
                    SET status = 'enviando', tentativas = tentativas + 1
                    WHERE id = :id AND status = 'pendente'";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::marcarEnviando: ' . $e->getMessage());
            return false;
        }
    }

    public function marcarEnviado(int $id, ?string $provider = null, ?string $providerMessageId = null): bool
    {
        try {
            $sql = "UPDATE notificacao_canais
                    SET status = 'enviado', enviado_em = NOW(), provider = :provider, provider_message_id = :pmsg, ultimo_erro = NULL
                    WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $id,
                'provider' => $provider,
                'pmsg' => $providerMessageId,
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::marcarEnviado: ' . $e->getMessage());
            return false;
        }
    }

    public function marcarEntregue(int $id): bool
    {
        try {
            $sql = "UPDATE notificacao_canais
                    SET status = 'entregue', entregue_em = NOW()
                    WHERE id = :id AND status IN ('enviado','entregue')";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::marcarEntregue: ' . $e->getMessage());
            return false;
        }
    }

    public function marcarFalho(int $id, ?string $erro = null, ?string $provider = null): bool
    {
        try {
            $sql = "UPDATE notificacao_canais
                    SET status = 'falho', ultimo_erro = :erro, provider = COALESCE(:provider, provider)
                    WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $id,
                'erro' => $erro,
                'provider' => $provider,
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::marcarFalho: ' . $e->getMessage());
            return false;
        }
    }

    public function marcarIgnorado(int $id, ?string $motivo = null): bool
    {
        try {
            $sql = "UPDATE notificacao_canais
                    SET status = 'ignorado', ultimo_erro = :motivo
                    WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id, 'motivo' => $motivo]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::marcarIgnorado: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Reagenda canal para nova tentativa (volta para 'pendente') aplicando backoff
     *
     * @param int $id
     * @param int $tentativaAtual
     * @return bool
     */
    public function agendarRetry(int $id, int $tentativaAtual): bool
    {
        try {
            // Backoff exponencial em minutos: 1, 5, 15, 45, 120
            $delays = [1, 5, 15, 45, 120];
            $idx = max(0, min(count($delays) - 1, $tentativaAtual - 1));
            $minutos = $delays[$idx];

            $sql = "UPDATE notificacao_canais
                    SET status = 'pendente', agendado_para = DATE_ADD(NOW(), INTERVAL :minutos MINUTE)
                    WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->bindValue(':minutos', $minutos, PDO::PARAM_INT);
            return $stmt->execute();
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::agendarRetry: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Marca canal como lido (in_app/inbox quando o usuario abre)
     */
    public function marcarLido(int $id): bool
    {
        try {
            $sql = "UPDATE notificacao_canais
                    SET lido_em = NOW()
                    WHERE id = :id AND lido_em IS NULL";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::marcarLido: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista canais de um dispatch
     */
    public function listarPorDispatch(int $dispatchId): array
    {
        try {
            $sql = "SELECT * FROM notificacao_canais WHERE dispatch_id = :id ORDER BY id ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $dispatchId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::listarPorDispatch: ' . $e->getMessage());
            return [];
        }
    }

    public function buscarPorId(int $id): array|false
    {
        try {
            $sql = "SELECT * FROM notificacao_canais WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoCanal::buscarPorId: ' . $e->getMessage());
            return false;
        }
    }
}
