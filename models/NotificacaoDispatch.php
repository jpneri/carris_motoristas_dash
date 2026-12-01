<?php
/**
 * Model para Dispatches do motor de notificacoes
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class NotificacaoDispatch
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria um dispatch para um destinatario
     *
     * @param array $dados [evento_id, destinatario_usuario_id, destinatario_email_snapshot?,
     *                      prioridade?, requer_acao?, agendado_para?, dedup_key?, expira_em?]
     * @return int|false
     */
    public function criar(array $dados): int|false
    {
        try {
            $sql = "INSERT INTO notificacao_dispatches (
                        evento_id, destinatario_usuario_id, destinatario_email_snapshot,
                        prioridade, requer_acao, agendado_para, dedup_key, expira_em
                    ) VALUES (
                        :evento_id, :destinatario_usuario_id, :destinatario_email_snapshot,
                        :prioridade, :requer_acao, :agendado_para, :dedup_key, :expira_em
                    )";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'evento_id' => (int)$dados['evento_id'],
                'destinatario_usuario_id' => (int)$dados['destinatario_usuario_id'],
                'destinatario_email_snapshot' => isset($dados['destinatario_email_snapshot']) ? trim($dados['destinatario_email_snapshot']) : null,
                'prioridade' => isset($dados['prioridade']) ? strtolower(trim($dados['prioridade'])) : 'media',
                'requer_acao' => !empty($dados['requer_acao']) ? 1 : 0,
                'agendado_para' => $dados['agendado_para'] ?? null,
                'dedup_key' => isset($dados['dedup_key']) ? trim($dados['dedup_key']) : null,
                'expira_em' => $dados['expira_em'] ?? null,
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoDispatch::criar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista dispatches com filtros simples (admin/dashboard)
     *
     * @param array $filtros [evento_id?, destinatario_usuario_id?, status?, evento?, operador_id?]
     * @param int $pagina
     * @param int $porPagina
     * @return array ['dados','total','pagina','total_paginas','por_pagina']
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 20): array
    {
        try {
            $offset = max(0, ($pagina - 1) * $porPagina);
            $where = ['1=1'];
            $params = [];

            if (!empty($filtros['evento_id'])) {
                $where[] = 'd.evento_id = :evento_id';
                $params['evento_id'] = (int)$filtros['evento_id'];
            }
            if (!empty($filtros['destinatario_usuario_id'])) {
                $where[] = 'd.destinatario_usuario_id = :destinatario_usuario_id';
                $params['destinatario_usuario_id'] = (int)$filtros['destinatario_usuario_id'];
            }
            if (!empty($filtros['status'])) {
                $where[] = 'd.status = :status';
                $params['status'] = trim($filtros['status']);
            }
            if (!empty($filtros['evento'])) {
                $where[] = 'e.evento = :evento';
                $params['evento'] = trim($filtros['evento']);
            }
            if (!empty($filtros['operador_id'])) {
                $where[] = 'e.operador_id = :operador_id';
                $params['operador_id'] = (int)$filtros['operador_id'];
            }

            $whereClause = implode(' AND ', $where);

            // Contagem
            $sqlCount = "SELECT COUNT(*) AS total
                         FROM notificacao_dispatches d
                         INNER JOIN notificacao_eventos e ON e.id = d.evento_id
                         WHERE $whereClause";
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute($params);
            $total = (int)($stmtCount->fetchColumn() ?: 0);

            // Dados
            $sql = "SELECT d.*, e.evento, e.entidade_tipo, e.entidade_id, e.operador_id
                    FROM notificacao_dispatches d
                    INNER JOIN notificacao_eventos e ON e.id = d.evento_id
                    WHERE $whereClause
                    ORDER BY d.criado_em DESC
                    LIMIT :limit OFFSET :offset";
            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue(':' . $k, $v);
            }
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'dados' => $dados,
                'total' => $total,
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total_paginas' => $porPagina > 0 ? (int)ceil($total / $porPagina) : 0
            ];
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoDispatch::listar: ' . $e->getMessage());
            return ['dados' => [], 'total' => 0, 'pagina' => $pagina, 'por_pagina' => $porPagina, 'total_paginas' => 0];
        }
    }

    /**
     * Atualiza o status do dispatch
     */
    public function atualizarStatus(int $id, string $status): bool
    {
        try {
            $statusValidos = ['pendente','processando','concluido','falho','cancelado'];
            if (!in_array($status, $statusValidos, true)) {
                return false;
            }
            $sql = "UPDATE notificacao_dispatches
                    SET status = :status
                    WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['status' => $status, 'id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoDispatch::atualizarStatus: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Recalcula o status agregado de um dispatch a partir dos canais
     *
     * Regras simples:
     *  - todos canais 'enviado'/'entregue'/'ignorado' -> concluido
     *  - existe canal 'pendente'/'enviando' -> mantem 'processando'
     *  - todos 'falho' -> falho
     */
    public function recalcularStatus(int $id): bool
    {
        try {
            $sql = "SELECT
                        SUM(CASE WHEN status IN ('pendente','enviando') THEN 1 ELSE 0 END) AS abertos,
                        SUM(CASE WHEN status = 'falho' THEN 1 ELSE 0 END) AS falhos,
                        COUNT(*) AS total
                    FROM notificacao_canais
                    WHERE dispatch_id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['abertos' => 0, 'falhos' => 0, 'total' => 0];

            $abertos = (int)$row['abertos'];
            $falhos = (int)$row['falhos'];
            $total = (int)$row['total'];

            if ($total === 0) {
                return $this->atualizarStatus($id, 'pendente');
            }
            if ($abertos > 0) {
                return $this->atualizarStatus($id, 'processando');
            }
            if ($falhos === $total) {
                return $this->atualizarStatus($id, 'falho');
            }
            return $this->atualizarStatus($id, 'concluido');
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoDispatch::recalcularStatus: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca dispatch por id (com evento)
     */
    public function buscarPorId(int $id): array|false
    {
        try {
            $sql = "SELECT d.*, e.evento, e.payload_json, e.entidade_tipo, e.entidade_id, e.operador_id
                    FROM notificacao_dispatches d
                    INNER JOIN notificacao_eventos e ON e.id = d.evento_id
                    WHERE d.id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return false;
            }
            $row['payload'] = !empty($row['payload_json']) ? json_decode($row['payload_json'], true) : null;
            return $row;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoDispatch::buscarPorId: ' . $e->getMessage());
            return false;
        }
    }
}
