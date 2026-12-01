<?php
/**
 * Model de Recompensas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Recompensa
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Lista recompensas com filtros e paginação
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $where = ['r.excluido = 0'];
        $params = [];

        // Filtro por nome
        if (!empty($filtros['nome'])) {
            $where[] = 'r.nome LIKE :nome';
            $params[':nome'] = '%' . $filtros['nome'] . '%';
        }

        // Filtro por tipo
        if (!empty($filtros['tipo'])) {
            $where[] = 'r.tipo = :tipo';
            $params[':tipo'] = $filtros['tipo'];
        }

        // Filtro por categoria (busca pelo nome da categoria)
        if (!empty($filtros['categoria'])) {
            $where[] = 'cat.nome = :categoria';
            $params[':categoria'] = $filtros['categoria'];
        }

        // Filtro por categoria_id
        if (!empty($filtros['categoria_id'])) {
            $where[] = 'r.categoria_id = :categoria_id';
            $params[':categoria_id'] = $filtros['categoria_id'];
        }

        // Filtro por status
        if (!empty($filtros['status'])) {
            $where[] = 'r.status = :status';
            $params[':status'] = $filtros['status'];
        }

        // Filtro por data de criação
        if (!empty($filtros['data_criacao'])) {
            $where[] = 'DATE(r.criado_em) = :data_criacao';
            $params[':data_criacao'] = $filtros['data_criacao'];
        }

        // Filtro por operadores (se fornecido)
        if (!empty($filtros['operadores_ids']) && is_array($filtros['operadores_ids'])) {
            $placeholders = [];
            foreach ($filtros['operadores_ids'] as $index => $operadorId) {
                $placeholder = ':operador_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $operadorId;
            }
            $where[] = 'EXISTS (
                SELECT 1 FROM recompensas_operadores ro
                WHERE ro.recompensa_id = r.id
                AND ro.operador_id IN (' . implode(',', $placeholders) . ')
            )';
        }

        $whereSQL = implode(' AND ', $where);

        // Contar total de registros
        $sqlCount = "SELECT COUNT(DISTINCT r.id) as total 
                     FROM recompensas r 
                     LEFT JOIN categorias_recompensas cat ON cat.id = r.categoria_id
                     WHERE {$whereSQL}";
        
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

        // Calcular offset
        $offset = ($pagina - 1) * $porPagina;

        // Buscar dados
        $sql = "SELECT r.*,
                cat.nome as categoria_nome,
                cat.tipo as categoria_tipo,
                GROUP_CONCAT(DISTINCT ro.operador_id) as operadores_ids,
                GROUP_CONCAT(DISTINCT o.nome SEPARATOR ', ') as operadores_nomes
                FROM recompensas r
                LEFT JOIN categorias_recompensas cat ON cat.id = r.categoria_id
                LEFT JOIN recompensas_operadores ro ON ro.recompensa_id = r.id
                LEFT JOIN operadores o ON o.id = ro.operador_id
                WHERE {$whereSQL}
                GROUP BY r.id
                ORDER BY r.criado_em DESC, r.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        
        // Bind parameters
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();
        $recompensas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Processar operadores_ids
        foreach ($recompensas as &$recompensa) {
            if (!empty($recompensa['operadores_ids'])) {
                $recompensa['operadores_ids'] = array_map('intval', explode(',', $recompensa['operadores_ids']));
            } else {
                $recompensa['operadores_ids'] = [];
            }
            
            // Não precisa remover imagem_caminho (é apenas uma string)
        }

        return [
            'dados' => $recompensas,
            'total' => $total,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'total_paginas' => ceil($total / $porPagina)
        ];
    }

    /**
     * Busca uma recompensa por ID
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT r.*,
                cat.nome as categoria_nome,
                cat.tipo as categoria_tipo,
                GROUP_CONCAT(DISTINCT ro.operador_id) as operadores_ids,
                GROUP_CONCAT(DISTINCT o.nome SEPARATOR ', ') as operadores_nomes
                FROM recompensas r
                LEFT JOIN categorias_recompensas cat ON cat.id = r.categoria_id
                LEFT JOIN recompensas_operadores ro ON ro.recompensa_id = r.id
                LEFT JOIN operadores o ON o.id = ro.operador_id
                WHERE r.id = :id AND r.excluido = 0
                GROUP BY r.id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $recompensa = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($recompensa) {
            // Processar operadores_ids
            if (!empty($recompensa['operadores_ids'])) {
                $recompensa['operadores_ids'] = array_map('intval', explode(',', $recompensa['operadores_ids']));
            } else {
                $recompensa['operadores_ids'] = [];
            }
            
            // Converter imagem do arquivo para base64 (se necessário para exibição)
            if (!empty($recompensa['imagem_caminho'])) {
                $caminhoCompleto = __DIR__ . '/../' . $recompensa['imagem_caminho'];
                if (file_exists($caminhoCompleto) && is_file($caminhoCompleto)) {
                    $conteudoArquivo = file_get_contents($caminhoCompleto);
                    $recompensa['imagem_base64'] = base64_encode($conteudoArquivo);
                    
                    // Detectar MIME type
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeType = finfo_file($finfo, $caminhoCompleto);
                    finfo_close($finfo);
                    $recompensa['imagem_mime_type'] = $mimeType ?: 'image/png';
                }
            }
        }

        return $recompensa ?: null;
    }

    /**
     * Cria uma nova recompensa
     */
    public function criar(array $dados): int
    {
        $this->pdo->beginTransaction();

        try {
            $sql = "INSERT INTO recompensas (
                        nome, tipo, categoria_id, descricao, instrucoes,
                        imagem_caminho,
                        quantidade_estoque, valor_real, moeda_valor,
                        prazo_retirada_dias, custo_recompensa, moeda_tipo,
                        data_expiracao, status
                    ) VALUES (
                        :nome, :tipo, :categoria_id, :descricao, :instrucoes,
                        :imagem_caminho,
                        :quantidade_estoque, :valor_real, :moeda_valor,
                        :prazo_retirada_dias, :custo_recompensa, :moeda_tipo,
                        :data_expiracao, :status
                    )";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':nome' => $dados['nome'],
                ':tipo' => $dados['tipo'],
                ':categoria_id' => $dados['categoria_id'] ?? null,
                ':descricao' => $dados['descricao'],
                ':instrucoes' => $dados['instrucoes'],
                ':imagem_caminho' => $dados['imagem_caminho'] ?? null,
                ':quantidade_estoque' => $dados['quantidade_estoque'],
                ':valor_real' => $dados['valor_real'],
                ':moeda_valor' => $dados['moeda_valor'] ?? 'EUR',
                ':prazo_retirada_dias' => $dados['prazo_retirada_dias'],
                ':custo_recompensa' => $dados['custo_recompensa'],
                ':moeda_tipo' => $dados['moeda_tipo'],
                ':data_expiracao' => $dados['data_expiracao'],
                ':status' => $dados['status'] ?? 'rascunho'
            ]);

            $recompensaId = (int)$this->pdo->lastInsertId();

            // Inserir operadores
            if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
                $this->vincularOperadores($recompensaId, $dados['operadores']);
            }

            $this->pdo->commit();
            return $recompensaId;

        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Atualiza uma recompensa existente
     */
    public function atualizar(int $id, array $dados): bool
    {
        $this->pdo->beginTransaction();

        try {
            // Monta SQL dinamicamente apenas com campos fornecidos
            $campos = [];
            $params = [':id' => $id];

            $camposPermitidos = [
                'nome', 'tipo', 'categoria_id', 'descricao', 'instrucoes',
                'imagem_caminho',
                'quantidade_estoque', 'valor_real', 'moeda_valor',
                'prazo_retirada_dias', 'custo_recompensa', 'moeda_tipo',
                'data_expiracao', 'status'
            ];

            foreach ($camposPermitidos as $campo) {
                if (array_key_exists($campo, $dados)) {
                    $campos[] = "{$campo} = :{$campo}";
                    $params[":{$campo}"] = $dados[$campo];
                }
            }

            if (empty($campos)) {
                throw new Exception('Nenhum campo para atualizar');
            }

            $sql = "UPDATE recompensas SET " . implode(', ', $campos) . " WHERE id = :id AND excluido = 0";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            // Atualizar operadores se fornecido
            if (array_key_exists('operadores', $dados)) {
                // Remove vínculos existentes
                $sqlDelete = "DELETE FROM recompensas_operadores WHERE recompensa_id = :id";
                $stmtDelete = $this->pdo->prepare($sqlDelete);
                $stmtDelete->execute([':id' => $id]);

                // Adiciona novos vínculos
                if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
                    $this->vincularOperadores($id, $dados['operadores']);
                }
            }

            $this->pdo->commit();
            return true;

        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Faz soft delete de uma recompensa
     */
    public function excluir(int $id): bool
    {
        try {
            $sql = "UPDATE recompensas SET excluido = 1 WHERE id = :id AND excluido = 0";
        $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            // Verificar se realmente atualizou alguma linha
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Erro ao excluir recompensa: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Vincula operadores a uma recompensa
     */
    private function vincularOperadores(int $recompensaId, array $operadoresIds): void
    {
        $sql = "INSERT INTO recompensas_operadores (recompensa_id, operador_id) VALUES (:recompensa_id, :operador_id)";
        $stmt = $this->pdo->prepare($sql);

        foreach ($operadoresIds as $operadorId) {
            $stmt->execute([
                ':recompensa_id' => $recompensaId,
                ':operador_id' => $operadorId
            ]);
        }
    }

    /**
     * Lista recompensas para API (inclui imagens em base64)
     */
    public function listarParaApi(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $resultado = $this->listar($filtros, $pagina, $porPagina);
        
        // Converter imagens do arquivo para base64 para cada recompensa
        foreach ($resultado['dados'] as &$recompensa) {
            if (!empty($recompensa['imagem_caminho'])) {
                $caminhoCompleto = __DIR__ . '/../' . $recompensa['imagem_caminho'];
                if (file_exists($caminhoCompleto) && is_file($caminhoCompleto)) {
                    $conteudoArquivo = file_get_contents($caminhoCompleto);
                    $recompensa['imagem_base64'] = base64_encode($conteudoArquivo);
                    
                    // Detectar MIME type
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeType = finfo_file($finfo, $caminhoCompleto);
                    finfo_close($finfo);
                    $recompensa['imagem_mime_type'] = $mimeType ?: 'image/png';
                }
            }
        }
        
        return $resultado;
    }
}

