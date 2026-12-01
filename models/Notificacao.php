<?php
/**
 * Model para Notificações
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Notificacao
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria uma nova notificação
     * 
     * @param int $usuarioId ID do usuário
     * @param int $operadorId ID do operador
     * @param array $dados Dados da notificação
     * @return int|false ID da notificação criada ou false em caso de erro
     */
    public function criar(int $usuarioId, int $operadorId, array $dados): int|false
    {
        try {
            // Preparar ação JSON
            $acaoJson = null;
            if (isset($dados['acao']) && is_array($dados['acao'])) {
                $acaoJson = json_encode($dados['acao'], JSON_UNESCAPED_UNICODE);
            }

            $sql = "INSERT INTO notificacoes (
                        usuario_id, operador_id, titulo, subtitulo, mensagem,
                        tipo, icone, imagem, acao, prioridade, data_expiracao
                    ) VALUES (
                        :usuario_id, :operador_id, :titulo, :subtitulo, :mensagem,
                        :tipo, :icone, :imagem, :acao, :prioridade, :data_expiracao
                    )";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'usuario_id' => $usuarioId,
                'operador_id' => $operadorId,
                'titulo' => trim($dados['titulo']),
                'subtitulo' => isset($dados['subtitulo']) ? trim($dados['subtitulo']) : null,
                'mensagem' => isset($dados['mensagem']) ? trim($dados['mensagem']) : null,
                'tipo' => trim($dados['tipo']),
                'icone' => isset($dados['icone']) ? trim($dados['icone']) : null,
                'imagem' => isset($dados['imagem']) ? trim($dados['imagem']) : null,
                'acao' => $acaoJson,
                'prioridade' => isset($dados['prioridade']) ? strtolower(trim($dados['prioridade'])) : 'media',
                'data_expiracao' => isset($dados['data_expiracao']) ? $dados['data_expiracao'] : null
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }

            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar notificação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista notificações de um usuário com filtros e paginação
     * 
     * @param int $usuarioId ID do usuário
     * @param array $filtros Filtros opcionais (lida, tipo)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int, 'nao_lidas' => int]
     */
    public function listar(int $usuarioId, array $filtros = [], int $pagina = 1, int $porPagina = 20): array
    {
        try {
            $offset = ($pagina - 1) * $porPagina;
            $where = ['usuario_id = :usuario_id'];
            $params = ['usuario_id' => $usuarioId];

            // Aplicar filtros
            if (isset($filtros['lida']) && $filtros['lida'] !== '') {
                $where[] = 'lida = :lida';
                $params['lida'] = filter_var($filtros['lida'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }

            if (!empty($filtros['tipo'])) {
                $where[] = 'tipo = :tipo';
                $params['tipo'] = trim($filtros['tipo']);
            }

            // Verificar expiração
            $where[] = '(expirada = 0 OR (data_expiracao IS NOT NULL AND data_expiracao > NOW()))';

            $whereClause = implode(' AND ', $where);

            // Query para contar total
            $sqlCount = "SELECT COUNT(*) as total 
                         FROM notificacoes 
                         WHERE $whereClause";
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute($params);
            $result = $stmtCount->fetch(PDO::FETCH_ASSOC);
            $total = $result ? (int)$result['total'] : 0;

            // Contar não lidas
            $sqlNaoLidas = "SELECT COUNT(*) as total 
                           FROM notificacoes 
                           WHERE usuario_id = :usuario_id 
                             AND lida = 0 
                             AND (expirada = 0 OR (data_expiracao IS NOT NULL AND data_expiracao > NOW()))";
            $stmtNaoLidas = $this->pdo->prepare($sqlNaoLidas);
            $stmtNaoLidas->execute(['usuario_id' => $usuarioId]);
            $resultNaoLidas = $stmtNaoLidas->fetch(PDO::FETCH_ASSOC);
            $naoLidas = $resultNaoLidas ? (int)$resultNaoLidas['total'] : 0;

            // Query para buscar dados
            $sql = "SELECT 
                    id,
                    titulo,
                    subtitulo,
                    mensagem,
                    tipo,
                    lida,
                    data_criacao,
                    data_leitura,
                    icone,
                    imagem,
                    acao,
                    prioridade,
                    expirada,
                    data_expiracao,
                    DATE_FORMAT(data_criacao, '%d/%b') AS data_formatada,
                    DATE_FORMAT(data_criacao, '%d de %M de %Y, %H:%i') AS data_completa
                FROM notificacoes
                WHERE $whereClause
                ORDER BY 
                    CASE prioridade
                        WHEN 'alta' THEN 1
                        WHEN 'media' THEN 2
                        WHEN 'baixa' THEN 3
                    END,
                    data_criacao DESC
                LIMIT :limit OFFSET :offset";

            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Processar dados
            $mesesPt = [
                'January' => 'janeiro', 'February' => 'fevereiro', 'March' => 'março',
                'April' => 'abril', 'May' => 'maio', 'June' => 'junho',
                'July' => 'julho', 'August' => 'agosto', 'September' => 'setembro',
                'October' => 'outubro', 'November' => 'novembro', 'December' => 'dezembro'
            ];

            $mesesAbrev = [
                'Jan' => 'jan', 'Feb' => 'fev', 'Mar' => 'mar', 'Apr' => 'abr',
                'May' => 'mai', 'Jun' => 'jun', 'Jul' => 'jul', 'Aug' => 'ago',
                'Sep' => 'set', 'Oct' => 'out', 'Nov' => 'nov', 'Dec' => 'dez'
            ];

            foreach ($dados as &$notificacao) {
                // Processar ação JSON
                if (!empty($notificacao['acao'])) {
                    $notificacao['acao'] = json_decode($notificacao['acao'], true);
                } else {
                    $notificacao['acao'] = null;
                }

                // Converter booleanos
                $notificacao['lida'] = (bool)$notificacao['lida'];
                $notificacao['expirada'] = (bool)$notificacao['expirada'];

                // Converter data_formatada para minúsculas
                if (!empty($notificacao['data_formatada'])) {
                    foreach ($mesesAbrev as $en => $pt) {
                        $notificacao['data_formatada'] = str_replace($en, $pt, $notificacao['data_formatada']);
                    }
                    $notificacao['data_formatada'] = strtolower($notificacao['data_formatada']);
                }

                // Converter data_completa para português
                if (!empty($notificacao['data_completa'])) {
                    foreach ($mesesPt as $en => $pt) {
                        $notificacao['data_completa'] = str_replace($en, $pt, $notificacao['data_completa']);
                    }
                }

                // Formatar data_criacao para ISO 8601
                if (!empty($notificacao['data_criacao'])) {
                    $dataObj = new DateTime($notificacao['data_criacao']);
                    $notificacao['data_criacao'] = $dataObj->format('Y-m-d\TH:i:s\Z');
                }

                // Formatar data_leitura
                if (!empty($notificacao['data_leitura'])) {
                    $dataObj = new DateTime($notificacao['data_leitura']);
                    $notificacao['data_leitura'] = $dataObj->format('Y-m-d\TH:i:s\Z');
                } else {
                    $notificacao['data_leitura'] = null;
                }

                // Formatar data_expiracao
                if (!empty($notificacao['data_expiracao'])) {
                    $dataObj = new DateTime($notificacao['data_expiracao']);
                    $notificacao['data_expiracao'] = $dataObj->format('Y-m-d\TH:i:s\Z');
                } else {
                    $notificacao['data_expiracao'] = null;
                }

                // Verificar se expirou
                if (!empty($notificacao['data_expiracao']) && strtotime($notificacao['data_expiracao']) < time()) {
                    $notificacao['expirada'] = true;
                }
            }

            $totalPaginas = $porPagina > 0 ? ceil($total / $porPagina) : 0;

            return [
                'dados' => $dados,
                'total' => $total,
                'pagina' => $pagina,
                'total_paginas' => $totalPaginas,
                'por_pagina' => $porPagina,
                'nao_lidas' => $naoLidas
            ];
        } catch (PDOException $e) {
            error_log('Erro SQL em Notificacao::listar(): ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Busca uma notificação por ID
     * 
     * @param int $id ID da notificação
     * @param int $usuarioId ID do usuário (para validação)
     * @return array|false
     */
    public function buscarPorId(int $id, int $usuarioId): array|false
    {
        try {
            $sql = "SELECT 
                    id,
                    titulo,
                    subtitulo,
                    mensagem,
                    tipo,
                    lida,
                    data_criacao,
                    data_leitura,
                    icone,
                    imagem,
                    acao,
                    prioridade,
                    expirada,
                    data_expiracao,
                    DATE_FORMAT(data_criacao, '%d/%b') AS data_formatada,
                    DATE_FORMAT(data_criacao, '%d de %M de %Y, %H:%i') AS data_completa
                FROM notificacoes
                WHERE id = :id AND usuario_id = :usuario_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id, 'usuario_id' => $usuarioId]);
            $notificacao = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($notificacao === false) {
                return false;
            }

            // Processar dados (mesmo processamento do listar)
            if (!empty($notificacao['acao'])) {
                $notificacao['acao'] = json_decode($notificacao['acao'], true);
            } else {
                $notificacao['acao'] = null;
            }

            $notificacao['lida'] = (bool)$notificacao['lida'];
            $notificacao['expirada'] = (bool)$notificacao['expirada'];

            // Formatar datas
            if (!empty($notificacao['data_criacao'])) {
                $dataObj = new DateTime($notificacao['data_criacao']);
                $notificacao['data_criacao'] = $dataObj->format('Y-m-d\TH:i:s\Z');
            }

            if (!empty($notificacao['data_leitura'])) {
                $dataObj = new DateTime($notificacao['data_leitura']);
                $notificacao['data_leitura'] = $dataObj->format('Y-m-d\TH:i:s\Z');
            } else {
                $notificacao['data_leitura'] = null;
            }

            if (!empty($notificacao['data_expiracao'])) {
                $dataObj = new DateTime($notificacao['data_expiracao']);
                $notificacao['data_expiracao'] = $dataObj->format('Y-m-d\TH:i:s\Z');
            } else {
                $notificacao['data_expiracao'] = null;
            }

            // Converter data_formatada e data_completa
            $mesesAbrev = ['Jan' => 'jan', 'Feb' => 'fev', 'Mar' => 'mar', 'Apr' => 'abr',
                          'May' => 'mai', 'Jun' => 'jun', 'Jul' => 'jul', 'Aug' => 'ago',
                          'Sep' => 'set', 'Oct' => 'out', 'Nov' => 'nov', 'Dec' => 'dez'];
            
            $mesesPt = ['January' => 'janeiro', 'February' => 'fevereiro', 'March' => 'março',
                       'April' => 'abril', 'May' => 'maio', 'June' => 'junho',
                       'July' => 'julho', 'August' => 'agosto', 'September' => 'setembro',
                       'October' => 'outubro', 'November' => 'novembro', 'December' => 'dezembro'];

            if (!empty($notificacao['data_formatada'])) {
                foreach ($mesesAbrev as $en => $pt) {
                    $notificacao['data_formatada'] = str_replace($en, $pt, $notificacao['data_formatada']);
                }
                $notificacao['data_formatada'] = strtolower($notificacao['data_formatada']);
            }

            if (!empty($notificacao['data_completa'])) {
                foreach ($mesesPt as $en => $pt) {
                    $notificacao['data_completa'] = str_replace($en, $pt, $notificacao['data_completa']);
                }
            }

            return $notificacao;
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar notificação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Marca uma notificação como lida
     * 
     * @param int $id ID da notificação
     * @param int $usuarioId ID do usuário (para validação)
     * @return bool
     */
    public function marcarComoLida(int $id, int $usuarioId): bool
    {
        try {
            $sql = "UPDATE notificacoes 
                    SET lida = 1, data_leitura = NOW() 
                    WHERE id = :id AND usuario_id = :usuario_id AND lida = 0";

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id, 'usuario_id' => $usuarioId]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao marcar notificação como lida: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Marca múltiplas notificações como lidas
     * 
     * @param array $ids Array de IDs das notificações
     * @param int $usuarioId ID do usuário (para validação)
     * @return int Número de notificações marcadas
     */
    public function marcarMultiplasComoLidas(array $ids, int $usuarioId): int
    {
        try {
            if (empty($ids)) {
                return 0;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge($ids, [$usuarioId]);

            $sql = "UPDATE notificacoes 
                    SET lida = 1, data_leitura = NOW() 
                    WHERE id IN ($placeholders) AND usuario_id = ? AND lida = 0";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log('Erro SQL ao marcar múltiplas notificações como lidas: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Deleta uma notificação
     * 
     * @param int $id ID da notificação
     * @param int $usuarioId ID do usuário (para validação)
     * @return bool
     */
    public function deletar(int $id, int $usuarioId): bool
    {
        try {
            $sql = "DELETE FROM notificacoes 
                    WHERE id = :id AND usuario_id = :usuario_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id, 'usuario_id' => $usuarioId]);

            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Erro SQL ao deletar notificação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Deleta múltiplas notificações
     * 
     * @param array $ids Array de IDs das notificações
     * @param int $usuarioId ID do usuário (para validação)
     * @return int Número de notificações deletadas
     */
    public function deletarMultiplas(array $ids, int $usuarioId): int
    {
        try {
            if (empty($ids)) {
                return 0;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge($ids, [$usuarioId]);

            $sql = "DELETE FROM notificacoes 
                    WHERE id IN ($placeholders) AND usuario_id = ?";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log('Erro SQL ao deletar múltiplas notificações: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Conta notificações não lidas de um usuário
     * 
     * @param int $usuarioId ID do usuário
     * @return int
     */
    public function contarNaoLidas(int $usuarioId): int
    {
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM notificacoes 
                    WHERE usuario_id = :usuario_id 
                      AND lida = 0 
                      AND (expirada = 0 OR (data_expiracao IS NOT NULL AND data_expiracao > NOW()))";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['usuario_id' => $usuarioId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            return $result ? (int)$result['total'] : 0;
        } catch (PDOException $e) {
            error_log('Erro SQL ao contar notificações não lidas: ' . $e->getMessage());
            return 0;
        }
    }

}

