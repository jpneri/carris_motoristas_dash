<?php
/**
 * Model para Desafios
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../config/database.php';

class Desafio
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Lista todos os desafios com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais (nome, status, operador, data_criacao)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['d.deleted_at IS NULL'];
        $params = [];

        // Aplicar filtros
        if (!empty($filtros['nome'])) {
            $where[] = 'd.nome LIKE :nome';
            $params['nome'] = '%' . $filtros['nome'] . '%';
        }

        if (!empty($filtros['status'])) {
            $where[] = 'd.status = :status';
            $params['status'] = $filtros['status'];
        }

        if (!empty($filtros['operadores'])) {
            // Buscar desafios que contenham qualquer um dos IDs de operadores
            $where[] = 'd.operadores IS NOT NULL AND d.operadores != ""';
        }

        // Filtro por operadores_ids específicos (para API)
        if (!empty($filtros['operadores_ids']) && is_array($filtros['operadores_ids'])) {
            $operadoresIds = array_map('intval', $filtros['operadores_ids']);
            $operadoresIds = array_filter($operadoresIds, function($id) { return $id > 0; });
            
            if (!empty($operadoresIds)) {
                // Criar condições JSON_CONTAINS para cada operador
                $condicoes = array();
                foreach ($operadoresIds as $index => $operadorId) {
                    $key = 'operador_id_' . $index;
                    // JSON_CONTAINS precisa de uma string JSON válida
                    $condicoes[] = "JSON_CONTAINS(d.operadores, :$key)";
                    $params[$key] = json_encode($operadorId);
                }
                
                if (!empty($condicoes)) {
                    // Incluir também itens onde operadores IS NULL (liberado para todos)
                    $where[] = '(' . implode(' OR ', $condicoes) . ' OR d.operadores IS NULL)';
                }
            }
        }

        if (!empty($filtros['data_criacao'])) {
            $where[] = 'DATE(d.created_at) = :data_criacao';
            $params['data_criacao'] = $filtros['data_criacao'];
        }

        $whereClause = implode(' AND ', $where);

        // Query para contar total
        $sqlCount = "SELECT COUNT(DISTINCT d.id) as total FROM desafio d WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];

        // Query para buscar dados com cálculo dinâmico de total_respostas
        $sql = "SELECT 
                    d.id,
                    d.nome,
                    d.subtitulo,
                    d.imagem,
                    d.data_expiracao,
                    d.limite_respostas,
                    d.descricao,
                    d.instrucoes,
                    d.operadores,
                    d.status,
                    COALESCE(COUNT(dr.id), 0) as total_respostas,
                    d.created_at,
                    d.updated_at,
                    d.tipo_quantidade_pessoas,
                    d.nivel,
                    d.tipo,
                    d.experiencia,
                    d.recompensa_moeda_ouro,
                    d.recompensa_moeda_prata
                FROM desafio d
                LEFT JOIN desafio_respostas dr ON d.id = dr.desafio_id
                WHERE $whereClause
                GROUP BY d.id, d.nome, d.subtitulo, d.imagem, d.data_expiracao, d.limite_respostas, 
                         d.descricao, d.instrucoes, d.operadores, d.status, d.created_at, d.updated_at, 
                         d.tipo_quantidade_pessoas, d.nivel, d.tipo, d.experiencia, 
                         d.recompensa_moeda_ouro, d.recompensa_moeda_prata
                ORDER BY d.created_at DESC, d.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Processar operadores (se for JSON, converter para array de IDs e buscar nomes)
        foreach ($dados as &$desafio) {
            // Salvar o valor do banco ANTES de sobrescrever
            $operadoresDoBanco = $desafio['operadores'] ?? null;
            
            $desafio['operadores_ids'] = [];
            $desafio['operadores'] = [];
            
            if (!empty($operadoresDoBanco)) {
                $operadoresJson = json_decode($operadoresDoBanco, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                    // Garantir que são inteiros
                    $operadoresIds = array_map('intval', array_filter($operadoresJson, 'is_numeric'));
                    $desafio['operadores_ids'] = $operadoresIds;
                    
                    // Buscar nomes dos operadores
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $desafio['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                } else {
                    // Se não for JSON válido, tentar tratar como texto separado por vírgula (compatibilidade)
                    $operadores = array_map('trim', explode(',', $operadoresDoBanco));
                    $operadoresIds = array_filter(array_map('intval', $operadores));
                    $desafio['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $desafio['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                }
            }
        }

        $totalPaginas = ceil($total / $porPagina);

        return [
            'dados' => $dados,
            'total' => $total,
            'pagina' => $pagina,
            'total_paginas' => $totalPaginas,
            'por_pagina' => $porPagina
        ];
    }

    /**
     * Busca um desafio por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        $sql = "SELECT 
                    id,
                    nome,
                    subtitulo,
                    imagem,
                    data_expiracao,
                    limite_respostas,
                    descricao,
                    instrucoes,
                    operadores,
                    status,
                    total_respostas,
                    created_at,
                    updated_at,
                    tipo_quantidade_pessoas,
                    nivel,
                    tipo,
                    experiencia,
                    recompensa_moeda_ouro,
                    recompensa_moeda_prata
                FROM desafio
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $desafio = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($desafio) {
            // Salvar o valor do banco ANTES de sobrescrever
            $operadoresDoBanco = $desafio['operadores'] ?? null;
            
            $desafio['operadores_ids'] = [];
            $desafio['operadores'] = [];
            
            if (!empty($operadoresDoBanco)) {
                $operadoresJson = json_decode($operadoresDoBanco, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                    // Garantir que são inteiros
                    $operadoresIds = array_map('intval', array_filter($operadoresJson, 'is_numeric'));
                    $desafio['operadores_ids'] = $operadoresIds;
                    
                    // Buscar nomes dos operadores
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $desafio['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                } else {
                    // Se não for JSON válido, tentar tratar como texto separado por vírgula (compatibilidade)
                    $operadores = array_map('trim', explode(',', $operadoresDoBanco));
                    $operadoresIds = array_filter(array_map('intval', $operadores));
                    $desafio['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $desafio['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                }
            }
        }

        return $desafio;
    }

    /**
     * Cria um novo desafio
     * 
     * @param array $dados
     * @return int ID do desafio criado
     */
    public function criar(array $dados): int
    {
        // Converter array de IDs de operadores para JSON
        $operadoresJson = null;
        if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
            // Garantir que são inteiros
            $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadoresJson = json_encode($operadoresIds);
            }
        } elseif (!empty($dados['operador'])) {
            // Se vier como string separada por vírgula (IDs)
            $operadores = array_map('trim', explode(',', $dados['operador']));
            $operadoresIds = array_map('intval', array_filter($operadores, 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadoresJson = json_encode($operadoresIds);
            }
        }
        
        $sql = "INSERT INTO desafio (
                    nome, imagem, data_expiracao, limite_respostas,
                    descricao, instrucoes, operadores, status,
                    tipo_quantidade_pessoas, nivel, tipo,
                    experiencia, recompensa_moeda_ouro, recompensa_moeda_prata
                ) VALUES (
                    :nome, :imagem, :data_expiracao, :limite_respostas,
                    :descricao, :instrucoes, :operadores, :status,
                    :tipo_quantidade_pessoas, :nivel, :tipo,
                    :experiencia, :recompensa_moeda_ouro, :recompensa_moeda_prata
                )";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'nome' => $dados['nome'],
                'imagem' => $dados['imagem'] ?? null,
                'data_expiracao' => $dados['data_expiracao'],
                'limite_respostas' => (int)$dados['limite_respostas'],
                'descricao' => $dados['descricao'],
                'instrucoes' => $dados['instrucoes'],
                'operadores' => $operadoresJson,
                'status' => $dados['status'] ?? 'rascunho',
                'tipo_quantidade_pessoas' => $dados['tipo_quantidade_pessoas'] ?? 'Individual',
                'nivel' => $dados['nivel'] ?? null,
                'tipo' => $dados['tipo'] ?? null,
                'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0,
                'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0,
                'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0
            ]);

            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar desafio: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            error_log('Dados: ' . print_r($dados, true));
            throw $e;
        }
    }

    /**
     * Atualiza um desafio existente
     * 
     * @param int $id
     * @param array $dados
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
    {
        // Buscar desafio atual para usar valores padrão se não fornecidos
        $desafioAtual = $this->buscarPorId($id);
        if (!$desafioAtual) {
            return false;
        }
        
        // Converter array de IDs de operadores para JSON
        $operadoresJson = null;
        if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
            // Garantir que são inteiros
            $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadoresJson = json_encode($operadoresIds);
            }
        } elseif (!empty($dados['operador'])) {
            // Se vier como string separada por vírgula (IDs)
            $operadores = array_map('trim', explode(',', $dados['operador']));
            $operadoresIds = array_map('intval', array_filter($operadores, 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadoresJson = json_encode($operadoresIds);
            }
        } elseif (!empty($desafioAtual['operadores'])) {
            // Se não foi enviado, manter o atual
            $operadoresJson = is_string($desafioAtual['operadores']) ? $desafioAtual['operadores'] : json_encode($desafioAtual['operadores']);
        }
        
        // Construir SQL dinamicamente - incluir imagem apenas se fornecida
        $setParts = [
            'nome = :nome',
            'data_expiracao = :data_expiracao',
            'limite_respostas = :limite_respostas',
            'descricao = :descricao',
            'instrucoes = :instrucoes',
            'operadores = :operadores',
            'status = :status',
            'tipo_quantidade_pessoas = :tipo_quantidade_pessoas',
            'nivel = :nivel',
            'tipo = :tipo',
            'experiencia = :experiencia',
            'recompensa_moeda_ouro = :recompensa_moeda_ouro',
            'recompensa_moeda_prata = :recompensa_moeda_prata'
        ];
        
        // Processar imagem (permite null para remover)
        if (array_key_exists('imagem', $dados)) {
            $setParts[] = 'imagem = :imagem';
        }
        
        $sql = "UPDATE desafio SET " . implode(', ', $setParts) . " WHERE id = :id";

        $params = [
            'id' => $id,
            'nome' => $dados['nome'],
            'data_expiracao' => $dados['data_expiracao'],
            'limite_respostas' => (int)$dados['limite_respostas'],
            'descricao' => $dados['descricao'],
            'instrucoes' => $dados['instrucoes'],
            'operadores' => $operadoresJson,
            'status' => $dados['status'] ?? $desafioAtual['status'] ?? 'rascunho',
            'tipo_quantidade_pessoas' => $dados['tipo_quantidade_pessoas'] ?? $desafioAtual['tipo_quantidade_pessoas'] ?? 'Individual',
            'nivel' => $dados['nivel'] ?? $desafioAtual['nivel'] ?? null,
            'tipo' => $dados['tipo'] ?? $desafioAtual['tipo'] ?? null,
            'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : ($desafioAtual['experiencia'] ?? 0),
            'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : ($desafioAtual['recompensa_moeda_ouro'] ?? 0),
            'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : ($desafioAtual['recompensa_moeda_prata'] ?? 0)
        ];
        
        // Adicionar imagem aos params apenas se estiver no array
        if (array_key_exists('imagem', $dados)) {
            $params['imagem'] = $dados['imagem'];
        }

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Exclui um desafio
     * 
     * @param int $id
     * @return bool
     */
    public function excluir(int $id): bool
    {
        // Soft delete - marcar como excluído ao invés de deletar
        $sql = "UPDATE desafio SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Conta o total de respostas de um desafio
     * 
     * @param int $id
     * @return int
     */
    public function contarRespostas(int $id): int
    {
        $sql = "SELECT COUNT(*) as total FROM desafio_respostas WHERE desafio_id = :desafio_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['desafio_id' => $id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($result['total'] ?? 0);
    }

    /**
     * Busca todas as perguntas de um desafio
     * 
     * @param int $desafioId
     * @return array
     */
    public function buscarPerguntas(int $desafioId): array
    {
        $sql = "SELECT 
                    id,
                    desafio_id,
                    pergunta,
                    descricao,
                    tipo,
                    ordem,
                    opcoes,
                    obrigatoria,
                    created_at,
                    updated_at
                FROM desafio_perguntas
                WHERE desafio_id = :desafio_id
                ORDER BY ordem ASC, id ASC";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['desafio_id' => $desafioId]);
            $perguntas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Processar opções JSON
            foreach ($perguntas as &$pergunta) {
                // Garantir que opcoes seja um array
                if (!empty($pergunta['opcoes'])) {
                    // Se for string, tentar decodificar JSON
                    if (is_string($pergunta['opcoes'])) {
                        $opcoesDecoded = json_decode($pergunta['opcoes'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($opcoesDecoded)) {
                            $pergunta['opcoes'] = $opcoesDecoded;
                        } else {
                            $pergunta['opcoes'] = [];
                        }
                    } elseif (is_array($pergunta['opcoes'])) {
                        // Já está correto
                    } else {
                        $pergunta['opcoes'] = [];
                    }
                } else {
                    $pergunta['opcoes'] = [];
                }
                
                // Garantir que todas as opções tenham estrutura correta
                if (is_array($pergunta['opcoes']) && !empty($pergunta['opcoes'])) {
                    $opcoesProcessadas = [];
                    foreach ($pergunta['opcoes'] as $index => $opcao) {
                        if (is_array($opcao)) {
                            $opcoesProcessadas[] = [
                                'id' => $opcao['id'] ?? ($index + 1),
                                'texto' => $opcao['texto'] ?? $opcao['text'] ?? (string)$opcao
                            ];
                        } elseif (is_string($opcao)) {
                            $opcoesProcessadas[] = [
                                'id' => $index + 1,
                                'texto' => $opcao
                            ];
                        }
                    }
                    $pergunta['opcoes'] = $opcoesProcessadas;
                }
                
                // Converter obrigatoria para int
                $pergunta['obrigatoria'] = isset($pergunta['obrigatoria']) ? (int)$pergunta['obrigatoria'] : 1;
            }
            unset($pergunta);
            
            return $perguntas;
            
        } catch (PDOException $e) {
            error_log('Erro ao buscar perguntas: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca respostas de um desafio com paginação
     * 
     * @param int $desafioId
     * @param int $pagina
     * @param int $porPagina
     * @param array $filtros
     * @return array
     */
    public function buscarRespostas(int $desafioId, int $pagina = 1, int $porPagina = 10, array $filtros = []): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['dr.desafio_id = :desafio_id'];
        $params = ['desafio_id' => $desafioId];
        
        // Filtros
        if (!empty($filtros['operador_id'])) {
            $where[] = 'a.operador_id = :operador_id';
            $params['operador_id'] = (int)$filtros['operador_id'];
        }
        
        if (!empty($filtros['data'])) {
            $where[] = 'DATE(dr.created_at) = :data';
            $params['data'] = $filtros['data'];
        }
        
        if (!empty($filtros['pesquisa'])) {
            $where[] = 'LOWER(CONCAT(a.nome, " ", a.apelido)) LIKE LOWER(:pesquisa_nome)';
            $pesquisaValue = '%' . trim($filtros['pesquisa']) . '%';
            $params['pesquisa_nome'] = $pesquisaValue;
        }
        
        $whereClause = implode(' AND ', $where);
        
        // Contar total
        $sqlCount = "SELECT COUNT(*) as total
                     FROM desafio_respostas dr
                     INNER JOIN aplicacao a ON dr.usuario_id = a.id";
        
        if (!empty($filtros['operador_id'])) {
            $sqlCount .= " INNER JOIN operadores o ON a.operador_id = o.id";
        }
        
        $sqlCount .= " WHERE $whereClause";
        
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];
        
        // Buscar dados
        $sql = "SELECT 
                    dr.id,
                    dr.desafio_id,
                    dr.usuario_id,
                    dr.respostas,
                    dr.arquivos,
                    dr.resposta_admin,
                    dr.recompensa_valor,
                    dr.recompensa_moeda,
                    dr.status,
                    dr.created_at,
                    CONCAT(a.nome, ' ', a.apelido) as usuario_nome,
                    a.email as usuario_email,
                    a.operador_id,
                    o.nome as operador_nome
                FROM desafio_respostas dr
                INNER JOIN aplicacao a ON dr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE $whereClause
                ORDER BY dr.created_at DESC
                LIMIT :limit OFFSET :offset";
        
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $respostas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Processar JSON de respostas e arquivos
        foreach ($respostas as &$resposta) {
            if (!empty($resposta['respostas'])) {
                $respostasJson = json_decode($resposta['respostas'], true);
                $resposta['respostas'] = json_last_error() === JSON_ERROR_NONE ? $respostasJson : [];
            } else {
                $resposta['respostas'] = [];
            }
            
            if (!empty($resposta['arquivos'])) {
                $arquivosJson = json_decode($resposta['arquivos'], true);
                $resposta['arquivos'] = json_last_error() === JSON_ERROR_NONE ? $arquivosJson : [];
            } else {
                $resposta['arquivos'] = [];
            }
        }
        
        $totalPaginas = ceil($total / $porPagina);
        
        return [
            'dados' => $respostas,
            'total' => $total,
            'pagina' => $pagina,
            'total_paginas' => $totalPaginas,
            'por_pagina' => $porPagina
        ];
    }

    /**
     * Busca estatísticas de respostas de um desafio
     * 
     * @param int $desafioId
     * @return array
     */
    public function buscarEstatisticas(int $desafioId): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_enviados,
                    SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) as total_concluidos,
                    SUM(CASE WHEN status = 'enviado' THEN 1 ELSE 0 END) as total_enviados_status,
                    SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) as total_pendentes,
                    SUM(CASE WHEN status = 'incompleto' THEN 1 ELSE 0 END) as total_incompletos
                FROM desafio_respostas
                WHERE desafio_id = :desafio_id";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['desafio_id' => $desafioId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'enviados' => (int)($result['total_enviados'] ?? 0),
            'concluidos' => (int)($result['total_concluidos'] ?? 0),
            'enviados_status' => (int)($result['total_enviados_status'] ?? 0),
            'pendentes' => (int)($result['total_pendentes'] ?? 0),
            'incompletos' => (int)($result['total_incompletos'] ?? 0)
        ];
    }

    /**
     * Cria uma nova pergunta para um desafio
     * 
     * @param int $desafioId
     * @param array $dados
     * @return int ID da pergunta criada
     */
    public function criarPergunta(int $desafioId, array $dados): int
    {
        error_log('[CRIAR PERGUNTA MODEL] ============================================');
        error_log('[CRIAR PERGUNTA MODEL] Iniciando criarPergunta()');
        error_log('[CRIAR PERGUNTA MODEL] Desafio ID: ' . $desafioId);
        error_log('[CRIAR PERGUNTA MODEL] Dados recebidos: ' . json_encode($dados, JSON_UNESCAPED_UNICODE));
        
        // Validar desafio_id
        if ($desafioId <= 0) {
            error_log('[CRIAR PERGUNTA MODEL] ERRO: ID do desafio inválido');
            throw new Exception('ID do desafio inválido');
        }
        
        // Verificar se o desafio existe
        error_log('[CRIAR PERGUNTA MODEL] Verificando se desafio existe...');
        $sqlCheck = "SELECT id FROM desafio WHERE id = :id AND deleted_at IS NULL";
        error_log('[CRIAR PERGUNTA MODEL] SQL Check: ' . $sqlCheck);
        error_log('[CRIAR PERGUNTA MODEL] Parâmetros Check: ' . json_encode(['id' => $desafioId]));
        
        $stmtCheck = $this->pdo->prepare($sqlCheck);
        $stmtCheck->execute(['id' => $desafioId]);
        $checkResult = $stmtCheck->fetch();
        
        if (!$checkResult) {
            error_log('[CRIAR PERGUNTA MODEL] ERRO: Desafio não encontrado');
            throw new Exception('Desafio não encontrado');
        }
        error_log('[CRIAR PERGUNTA MODEL] ✅ Desafio encontrado');
        
        // Validar campos obrigatórios
        if (empty($dados['pergunta']) || trim($dados['pergunta']) === '') {
            error_log('[CRIAR PERGUNTA MODEL] ERRO: Pergunta vazia');
            throw new Exception('O texto da pergunta é obrigatório');
        }
        
        if (empty($dados['tipo'])) {
            error_log('[CRIAR PERGUNTA MODEL] ERRO: Tipo não informado');
            throw new Exception('O tipo da pergunta é obrigatório');
        }
        
        // Validar tipo
        $tiposValidos = ['selecao_multipla', 'selecao_unica', 'texto', 'upload_documento', 'avaliacao_qualidade', 'avaliacao_dificuldade'];
        if (!in_array($dados['tipo'], $tiposValidos)) {
            error_log('[CRIAR PERGUNTA MODEL] ERRO: Tipo inválido: ' . $dados['tipo']);
            throw new Exception('Tipo de pergunta inválido');
        }
        error_log('[CRIAR PERGUNTA MODEL] ✅ Tipo válido: ' . $dados['tipo']);
        
        // Buscar a maior ordem atual para esta pergunta
        error_log('[CRIAR PERGUNTA MODEL] Buscando ordem máxima...');
        $sqlOrdem = "SELECT MAX(ordem) as max_ordem FROM desafio_perguntas WHERE desafio_id = :desafio_id";
        error_log('[CRIAR PERGUNTA MODEL] SQL Ordem: ' . $sqlOrdem);
        error_log('[CRIAR PERGUNTA MODEL] Parâmetros Ordem: ' . json_encode(['desafio_id' => $desafioId]));
        
        $stmtOrdem = $this->pdo->prepare($sqlOrdem);
        $stmtOrdem->execute(['desafio_id' => $desafioId]);
        $resultOrdem = $stmtOrdem->fetch(PDO::FETCH_ASSOC);
        $novaOrdem = (int)($resultOrdem['max_ordem'] ?? 0) + 1;
        error_log('[CRIAR PERGUNTA MODEL] Nova ordem calculada: ' . $novaOrdem);
        
        // Preparar opções JSON se necessário
        $opcoesJson = null;
        if (($dados['tipo'] === 'selecao_multipla' || $dados['tipo'] === 'selecao_unica') && !empty($dados['opcoes']) && is_array($dados['opcoes'])) {
            $opcoesJson = json_encode($dados['opcoes'], JSON_UNESCAPED_UNICODE);
            error_log('[CRIAR PERGUNTA MODEL] Opções JSON preparadas: ' . $opcoesJson);
        } else {
            error_log('[CRIAR PERGUNTA MODEL] Sem opções (tipo: ' . $dados['tipo'] . ')');
        }
        
        $sql = "INSERT INTO desafio_perguntas (
                    desafio_id,
                    pergunta,
                    descricao,
                    tipo,
                    ordem,
                    opcoes,
                    obrigatoria
                ) VALUES (
                    :desafio_id,
                    :pergunta,
                    :descricao,
                    :tipo,
                    :ordem,
                    :opcoes,
                    :obrigatoria
                )";
        
        $params = [
            'desafio_id' => $desafioId,
            'pergunta' => trim($dados['pergunta']),
            'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null,
            'tipo' => $dados['tipo'],
            'ordem' => $novaOrdem,
            'opcoes' => $opcoesJson,
            'obrigatoria' => isset($dados['obrigatoria']) ? (int)$dados['obrigatoria'] : 1
        ];
        
        error_log('[CRIAR PERGUNTA MODEL] ============================================');
        error_log('[CRIAR PERGUNTA MODEL] SQL FINAL:');
        error_log($sql);
        error_log('[CRIAR PERGUNTA MODEL] ============================================');
        error_log('[CRIAR PERGUNTA MODEL] PARÂMETROS:');
        error_log(json_encode($params, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        error_log('[CRIAR PERGUNTA MODEL] ============================================');
        
        // Construir SQL com valores para log (apenas para visualização)
        $sqlLog = $sql;
        foreach ($params as $key => $value) {
            if ($value === null) {
                $sqlLog = str_replace(':' . $key, 'NULL', $sqlLog);
            } else {
                $sqlLog = str_replace(':' . $key, "'" . addslashes($value) . "'", $sqlLog);
            }
        }
        error_log('[CRIAR PERGUNTA MODEL] SQL COM VALORES (apenas para visualização):');
        error_log($sqlLog);
        error_log('[CRIAR PERGUNTA MODEL] ============================================');
        
        try {
            error_log('[CRIAR PERGUNTA MODEL] Preparando statement...');
            $stmt = $this->pdo->prepare($sql);
            error_log('[CRIAR PERGUNTA MODEL] Executando statement...');
            $stmt->execute($params);
            $lastInsertId = (int)$this->pdo->lastInsertId();
            error_log('[CRIAR PERGUNTA MODEL] ✅ INSERT executado com sucesso!');
            error_log('[CRIAR PERGUNTA MODEL] Last Insert ID: ' . $lastInsertId);
            error_log('[CRIAR PERGUNTA MODEL] ============================================');
            return $lastInsertId;
        } catch (PDOException $e) {
            error_log('[CRIAR PERGUNTA MODEL] ============================================');
            error_log('[CRIAR PERGUNTA MODEL] ❌ ERRO SQL:');
            error_log('[CRIAR PERGUNTA MODEL] Mensagem: ' . $e->getMessage());
            error_log('[CRIAR PERGUNTA MODEL] Código: ' . $e->getCode());
            error_log('[CRIAR PERGUNTA MODEL] SQL State: ' . $e->errorInfo[0] ?? 'N/A');
            error_log('[CRIAR PERGUNTA MODEL] Driver Error Code: ' . ($e->errorInfo[1] ?? 'N/A'));
            error_log('[CRIAR PERGUNTA MODEL] Driver Error Message: ' . ($e->errorInfo[2] ?? 'N/A'));
            error_log('[CRIAR PERGUNTA MODEL] ============================================');
            throw $e;
        }
    }

    /**
     * Atualiza uma pergunta existente
     * 
     * @param int $perguntaId
     * @param array $dados
     * @return bool
     */
    public function atualizarPergunta(int $perguntaId, array $dados): bool
    {
        // Se for atualização parcial (apenas ordem ou apenas opções)
        if (!isset($dados['pergunta']) && !isset($dados['tipo'])) {
            $campos = [];
            $params = ['id' => $perguntaId];
            
            if (isset($dados['ordem'])) {
                $campos[] = 'ordem = :ordem';
                $params['ordem'] = (int)$dados['ordem'];
            }
            
            if (isset($dados['opcoes'])) {
                $campos[] = 'opcoes = :opcoes';
                $opcoesJson = is_array($dados['opcoes']) ? json_encode($dados['opcoes']) : $dados['opcoes'];
                $params['opcoes'] = $opcoesJson;
            }
            
            if (empty($campos)) {
                return false;
            }
            
            $sql = "UPDATE desafio_perguntas SET " . implode(', ', $campos) . " WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        }
        
        // Atualização completa
        // Preparar opções JSON se necessário
        $opcoesJson = null;
        if (isset($dados['tipo']) && ($dados['tipo'] === 'selecao_multipla' || $dados['tipo'] === 'selecao_unica')) {
            if (!empty($dados['opcoes']) && is_array($dados['opcoes'])) {
                $opcoesJson = json_encode($dados['opcoes']);
            }
        }
        
        $sql = "UPDATE desafio_perguntas SET
                    pergunta = :pergunta,
                    descricao = :descricao,
                    tipo = :tipo,
                    opcoes = :opcoes,
                    obrigatoria = :obrigatoria
                WHERE id = :id";
        
        $params = [
            'id' => $perguntaId,
            'pergunta' => $dados['pergunta'],
            'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null,
            'tipo' => $dados['tipo'],
            'opcoes' => $opcoesJson,
            'obrigatoria' => isset($dados['obrigatoria']) ? (int)$dados['obrigatoria'] : 1
        ];
        
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }
    
    /**
     * Exclui uma pergunta
     * 
     * @param int $perguntaId
     * @return bool
     */
    public function excluirPergunta(int $perguntaId): bool
    {
        $sql = "DELETE FROM desafio_perguntas WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(['id' => $perguntaId]);
    }
    
    /**
     * Reordena as perguntas de um desafio
     * 
     * @param int $desafioId
     * @param array $novaOrdem Array com ['id' => perguntaId, 'ordem' => novaOrdem]
     * @return bool
     */
    public function reordenarPerguntas(int $desafioId, array $novaOrdem): bool
    {
        try {
            $this->pdo->beginTransaction();
            
            foreach ($novaOrdem as $item) {
                if (!isset($item['id']) || !isset($item['ordem'])) {
                    throw new Exception('Formato inválido para reordenação');
                }
                
                $perguntaId = (int)$item['id'];
                $ordem = (int)$item['ordem'];
                
                // Verificar se a pergunta pertence ao desafio
                $sqlCheck = "SELECT id FROM desafio_perguntas WHERE id = :id AND desafio_id = :desafio_id";
                $stmtCheck = $this->pdo->prepare($sqlCheck);
                $stmtCheck->execute(['id' => $perguntaId, 'desafio_id' => $desafioId]);
                if (!$stmtCheck->fetch()) {
                    throw new Exception("Pergunta ID $perguntaId não pertence ao desafio ID $desafioId");
                }
                
                // Atualizar ordem
                $sqlUpdate = "UPDATE desafio_perguntas SET ordem = :ordem WHERE id = :id";
                $stmtUpdate = $this->pdo->prepare($sqlUpdate);
                $stmtUpdate->execute(['id' => $perguntaId, 'ordem' => $ordem]);
            }
            
            $this->pdo->commit();
            return true;
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            error_log('Erro ao reordenar perguntas: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Busca uma resposta específica de um usuário para um desafio
     * 
     * @param int $desafioId
     * @param int $usuarioId
     * @return array|false
     */
    public function buscarRespostaUsuario(int $desafioId, int $usuarioId): array|false
    {
        $sql = "SELECT 
                    dr.id,
                    dr.desafio_id,
                    dr.usuario_id,
                    dr.respostas,
                    dr.arquivos,
                    dr.resposta_admin,
                    dr.recompensa_valor,
                    dr.recompensa_moeda,
                    dr.status,
                    dr.created_at,
                    dr.updated_at,
                    CONCAT(a.nome, ' ', a.apelido) as usuario_nome,
                    a.email as usuario_email,
                    a.operador_id,
                    o.nome as operador_nome
                FROM desafio_respostas dr
                INNER JOIN aplicacao a ON dr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE dr.desafio_id = :desafio_id AND dr.usuario_id = :usuario_id
                ORDER BY dr.created_at DESC
                LIMIT 1";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'desafio_id' => $desafioId,
            'usuario_id' => $usuarioId
        ]);
        
        $resposta = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($resposta) {
            // Processar JSON
            if (!empty($resposta['respostas'])) {
                $respostasJson = json_decode($resposta['respostas'], true);
                $resposta['respostas'] = json_last_error() === JSON_ERROR_NONE ? $respostasJson : [];
            } else {
                $resposta['respostas'] = [];
            }
            
            if (!empty($resposta['arquivos'])) {
                $arquivosJson = json_decode($resposta['arquivos'], true);
                $resposta['arquivos'] = json_last_error() === JSON_ERROR_NONE ? $arquivosJson : [];
            } else {
                $resposta['arquivos'] = [];
            }
        }
        
        return $resposta;
    }
    
    /**
     * Atualiza uma resposta de desafio (resposta da administração, recompensa, status)
     * 
     * @param int $desafioId
     * @param int $usuarioId
     * @param array $dados
     * @return bool
     */
    public function atualizarResposta(int $desafioId, int $usuarioId, array $dados): bool
    {
        $sql = "UPDATE desafio_respostas SET 
                    resposta_admin = :resposta_admin,
                    recompensa_valor = :recompensa_valor,
                    recompensa_moeda = :recompensa_moeda,
                    status = :status,
                    updated_at = NOW()
                WHERE desafio_id = :desafio_id AND usuario_id = :usuario_id";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([
                'desafio_id' => $desafioId,
                'usuario_id' => $usuarioId,
                'resposta_admin' => !empty($dados['resposta_admin']) ? trim($dados['resposta_admin']) : null,
                'recompensa_valor' => isset($dados['recompensa_valor']) ? (int)$dados['recompensa_valor'] : 0,
                'recompensa_moeda' => !empty($dados['recompensa_moeda']) && in_array($dados['recompensa_moeda'], ['ouro', 'prata']) ? $dados['recompensa_moeda'] : null,
                'status' => $dados['status'] ?? 'concluido'
            ]);
            
            // Verificar se alguma linha foi afetada
            if ($result && $stmt->rowCount() > 0) {
                return true;
            }
            
            // Se não afetou nenhuma linha, pode ser que a resposta não exista
            error_log('Nenhuma linha foi atualizada. Desafio ID: ' . $desafioId . ', Usuario ID: ' . $usuarioId);
            return false;
        } catch (PDOException $e) {
            error_log('Erro ao atualizar resposta: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            error_log('Dados: ' . json_encode($dados));
            return false;
        }
    }
    
    /**
     * Adiciona uma opção a uma pergunta
     * 
     * @param int $perguntaId
     * @param string $texto
     * @return int|false Retorna o ID da opção criada ou false em caso de erro
     */
    public function adicionarOpcao(int $perguntaId, string $texto)
    {
        // Buscar pergunta atual
        $sqlPergunta = "SELECT opcoes FROM desafio_perguntas WHERE id = :id";
        $stmtPergunta = $this->pdo->prepare($sqlPergunta);
        $stmtPergunta->execute(['id' => $perguntaId]);
        $pergunta = $stmtPergunta->fetch(PDO::FETCH_ASSOC);
        
        if (!$pergunta) {
            return false;
        }
        
        // Decodificar opções existentes
        $opcoes = [];
        if (!empty($pergunta['opcoes'])) {
            $opcoesDecoded = json_decode($pergunta['opcoes'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($opcoesDecoded)) {
                $opcoes = $opcoesDecoded;
            }
        }
        
        // Adicionar nova opção
        $novaOpcaoId = !empty($opcoes) ? max(array_column($opcoes, 'id')) + 1 : 1;
        $opcoes[] = [
            'id' => $novaOpcaoId,
            'texto' => $texto
        ];
        
        // Atualizar no banco
        $sql = "UPDATE desafio_perguntas SET opcoes = :opcoes WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $sucesso = $stmt->execute([
            'id' => $perguntaId,
            'opcoes' => json_encode($opcoes)
        ]);
        
        if ($sucesso) {
            return $novaOpcaoId;
        }
        
        return false;
    }
    
    /**
     * Remove uma opção de uma pergunta
     * 
     * @param int $perguntaId
     * @param int $opcaoId
     * @return bool
     */
    public function removerOpcao(int $perguntaId, int $opcaoId): bool
    {
        // Buscar pergunta atual
        $sqlPergunta = "SELECT opcoes FROM desafio_perguntas WHERE id = :id";
        $stmtPergunta = $this->pdo->prepare($sqlPergunta);
        $stmtPergunta->execute(['id' => $perguntaId]);
        $pergunta = $stmtPergunta->fetch(PDO::FETCH_ASSOC);
        
        if (!$pergunta) {
            return false;
        }
        
        // Decodificar opções existentes
        $opcoes = [];
        if (!empty($pergunta['opcoes'])) {
            $opcoesDecoded = json_decode($pergunta['opcoes'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($opcoesDecoded)) {
                $opcoes = $opcoesDecoded;
            }
        }
        
        // Remover opção
        $opcoes = array_filter($opcoes, function($opcao) use ($opcaoId) {
            return ($opcao['id'] ?? 0) != $opcaoId;
        });
        $opcoes = array_values($opcoes); // Reindexar array
        
        // Atualizar no banco
        $sql = "UPDATE desafio_perguntas SET opcoes = :opcoes WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            'id' => $perguntaId,
            'opcoes' => !empty($opcoes) ? json_encode($opcoes) : null
        ]);
    }
}

