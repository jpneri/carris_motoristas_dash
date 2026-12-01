<?php
/**
 * Model para Feedbacks
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../config/database.php';

class Feedback
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Lista todos os feedbacks com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais (nome, status, operador, data_criacao)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['f.deleted_at IS NULL'];
        $params = [];

        // Aplicar filtros
        if (!empty($filtros['nome'])) {
            $where[] = 'f.nome LIKE :nome';
            $params['nome'] = '%' . $filtros['nome'] . '%';
        }

        if (!empty($filtros['status'])) {
            $where[] = 'f.status = :status';
            $params['status'] = $filtros['status'];
        }

        // Filtro por operador (pode ser ID ou nome)
        if (!empty($filtros['operador'])) {
            $operadorFiltro = trim($filtros['operador']);
            // Se for numérico, tratar como ID
            if (is_numeric($operadorFiltro)) {
                $operadorId = (int)$operadorFiltro;
                $where[] = "JSON_CONTAINS(f.operadores, :operador_id)";
                $params['operador_id'] = json_encode($operadorId);
            } else {
                // Se for texto, buscar por nome (precisa fazer JOIN com operadores)
                // Por enquanto, usar LIKE no JSON (menos eficiente mas funciona)
                $where[] = 'f.operadores LIKE :operadores';
                $params['operadores'] = '%' . $operadorFiltro . '%';
            }
        }

        if (!empty($filtros['operadores'])) {
            $where[] = 'f.operadores LIKE :operadores';
            $params['operadores'] = '%' . $filtros['operadores'] . '%';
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
                    $condicoes[] = "JSON_CONTAINS(f.operadores, :$key)";
                    $params[$key] = json_encode($operadorId);
                }
                
                if (!empty($condicoes)) {
                    $where[] = '(' . implode(' OR ', $condicoes) . ')';
                }
            }
        }

        if (!empty($filtros['data_criacao'])) {
            $where[] = 'DATE(f.created_at) = :data_criacao';
            $params['data_criacao'] = $filtros['data_criacao'];
        }

        $whereClause = implode(' AND ', $where);

        // Query para contar total
        $sqlCount = "SELECT COUNT(DISTINCT f.id) as total FROM feedback f WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];

        // Query para buscar dados com cálculo dinâmico de total_respostas
        $sql = "SELECT 
                    f.id,
                    f.imagem,
                    f.nome,
                    f.data_expiracao,
                    f.limite_respostas,
                    f.descricao,
                    f.instrucoes,
                    f.operadores,
                    f.nivel,
                    f.experiencia,
                    f.recompensa_moeda_ouro,
                    f.recompensa_moeda_prata,
                    f.status,
                    COALESCE(COUNT(fr.id), 0) as total_respostas,
                    f.created_at,
                    f.updated_at
                FROM feedback f
                LEFT JOIN feedback_respostas fr ON f.id = fr.feedback_id
                WHERE $whereClause
                GROUP BY f.id, f.imagem, f.nome, f.data_expiracao, f.limite_respostas, 
                         f.descricao, f.instrucoes, f.operadores, f.nivel, f.experiencia, 
                         f.recompensa_moeda_ouro, f.recompensa_moeda_prata, f.status, 
                         f.created_at, f.updated_at
                ORDER BY f.created_at DESC, f.id DESC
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
        foreach ($dados as &$feedback) {
            // IMPORTANTE: Salvar o valor original do campo operadores ANTES de processar
            // PDO pode retornar como string, null, ou já processado
            $operadoresRaw = isset($feedback['operadores']) ? $feedback['operadores'] : null;
            
            // Converter para string se necessário (pode vir como resource ou outro tipo)
            if ($operadoresRaw !== null && !is_string($operadoresRaw)) {
                $operadoresRaw = (string)$operadoresRaw;
            }
            
            // Debug: verificar o valor bruto
            error_log("DEBUG listar - Feedback ID: {$feedback['id']}, Operadores raw: " . var_export($operadoresRaw, true) . ", Type: " . gettype($operadoresRaw));
            
            // Inicializar arrays
            $feedback['operadores_ids'] = [];
            $operadoresNomesArray = [];
            
            // Processar o campo operadores (que vem como string JSON do banco: "[6,3]")
            if (!empty($operadoresRaw) && $operadoresRaw !== null && trim($operadoresRaw) !== '' && trim($operadoresRaw) !== 'null') {
                // Tentar fazer decode do JSON
                $operadorJson = json_decode($operadoresRaw, true);
                $jsonError = json_last_error();
                
                error_log("DEBUG listar - Feedback ID: {$feedback['id']}, JSON decode error: $jsonError, Decoded: " . var_export($operadorJson, true));
                
                if ($jsonError === JSON_ERROR_NONE && is_array($operadorJson)) {
                    // É JSON válido - processar array
                    $operadoresIds = array_map('intval', array_filter($operadorJson, 'is_numeric'));
                    $feedback['operadores_ids'] = $operadoresIds;
                    
                    error_log("DEBUG listar - Feedback ID: {$feedback['id']}, Operadores IDs: " . var_export($operadoresIds, true));
                    
                    // Buscar nomes dos operadores
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $operadoresNomesArray = array_column($operadoresNomes, 'nome');
                        
                        error_log("DEBUG listar - Feedback ID: {$feedback['id']}, Operadores nomes encontrados: " . var_export($operadoresNomesArray, true));
                    }
                } else {
                    // Se não for JSON válido, tentar tratar como texto separado por vírgula (compatibilidade)
                    $operadores = array_map('trim', explode(',', $operadoresRaw));
                    $operadoresIds = array_filter(array_map('intval', $operadores));
                    $feedback['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $operadoresNomesArray = array_column($operadoresNomes, 'nome');
                    }
                }
            } else {
                error_log("DEBUG listar - Feedback ID: {$feedback['id']}, Operadores raw está vazio ou null");
            }
            
            // Atribuir nomes dos operadores (mantém compatibilidade)
            $feedback['operadores'] = $operadoresNomesArray;
            
            error_log("DEBUG listar - Feedback ID: {$feedback['id']}, Operadores final: " . var_export($operadoresNomesArray, true));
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
     * Busca um feedback por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        $sql = "SELECT 
                    id,
                    imagem,
                    nome,
                    data_expiracao,
                    limite_respostas,
                    descricao,
                    instrucoes,
                    operadores,
                    nivel,
                    experiencia,
                    recompensa_moeda_ouro,
                    recompensa_moeda_prata,
                    status,
                    created_at,
                    updated_at
                FROM feedback
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $feedback = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($feedback) {
            // IMPORTANTE: Salvar o valor original do campo operadores ANTES de processar
            $operadoresRaw = $feedback['operadores'] ?? null;
            
            // Debug: verificar o valor bruto do campo operadores
            error_log("DEBUG buscarPorId - ID: $id, Operadores raw: " . var_export($operadoresRaw, true));
            
            // Inicializar arrays
            $feedback['operadores_ids'] = [];
            $operadoresNomesArray = [];
            
            // Processar o campo operadores (que vem como string JSON do banco: "[6,3]")
            if (!empty($operadoresRaw)) {
                // Tentar fazer decode do JSON
                $operadorJson = json_decode($operadoresRaw, true);
                
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadorJson)) {
                    // É JSON válido - processar array
                    $operadoresIds = array_map('intval', array_filter($operadorJson, 'is_numeric'));
                    $feedback['operadores_ids'] = $operadoresIds;
                    
                    // Buscar nomes dos operadores
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $operadoresNomesArray = array_column($operadoresNomes, 'nome');
                    }
                } else {
                    // Se não for JSON válido, tentar tratar como texto separado por vírgula (compatibilidade)
                    $operadores = array_map('trim', explode(',', $operadoresRaw));
                    $operadoresIds = array_filter(array_map('intval', $operadores));
                    $feedback['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $operadoresNomesArray = array_column($operadoresNomes, 'nome');
                    }
                }
            }
            
            // Atribuir nomes dos operadores (mantém compatibilidade)
            $feedback['operadores'] = $operadoresNomesArray;
            
            // Debug: verificar resultado final
            error_log("DEBUG buscarPorId - ID: $id, Operadores IDs processados: " . var_export($feedback['operadores_ids'], true));
        }

        return $feedback;
    }

    /**
     * Cria um novo feedback
     * 
     * @param array $dados
     * @return int ID do feedback criado
     */
    public function criar(array $dados): int
    {
        // Converter array de IDs de operadores para JSON
        $operadorJson = null;
        if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
            // Garantir que são inteiros
            $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadorJson = json_encode($operadoresIds);
            }
        } elseif (!empty($dados['operador'])) {
            // Se vier como string separada por vírgula (IDs)
            $operadores = array_map('trim', explode(',', $dados['operador']));
            $operadoresIds = array_map('intval', array_filter($operadores, 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadorJson = json_encode($operadoresIds);
            }
        }

        $sql = "INSERT INTO feedback (
                    imagem, nome, data_expiracao, limite_respostas,
                    descricao, instrucoes, operadores, nivel, experiencia,
                    recompensa_moeda_ouro, recompensa_moeda_prata, status
                ) VALUES (
                    :imagem, :nome, :data_expiracao, :limite_respostas,
                    :descricao, :instrucoes, :operadores, :nivel, :experiencia,
                    :recompensa_moeda_ouro, :recompensa_moeda_prata, :status
                )";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'imagem' => $dados['imagem'] ?? null,
                'nome' => $dados['nome'],
                'data_expiracao' => $dados['data_expiracao'],
                'limite_respostas' => (int)$dados['limite_respostas'],
                'descricao' => $dados['descricao'],
                'instrucoes' => $dados['instrucoes'],
                'operadores' => $operadorJson,
                'nivel' => $dados['nivel'] ?? null,
                'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0,
                'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0,
                'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0,
                'status' => $dados['status'] ?? 'rascunho'
            ]);

            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar feedback: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            error_log('Dados: ' . print_r($dados, true));
            throw $e;
        }
    }

    /**
     * Atualiza um feedback existente
     * 
     * @param int $id
     * @param array $dados
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
    {
        // Converter array de IDs de operadores para JSON
        $operadorJson = null;
        $atualizarOperadores = false;
        
        if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
            // Garantir que são inteiros
            $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadorJson = json_encode($operadoresIds);
                $atualizarOperadores = true;
            }
        } elseif (isset($dados['operador']) && $dados['operador'] !== '' && $dados['operador'] !== null) {
            // Se vier como string separada por vírgula (IDs)
            $operadores = array_map('trim', explode(',', $dados['operador']));
            $operadoresIds = array_map('intval', array_filter($operadores, 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadorJson = json_encode($operadoresIds);
                $atualizarOperadores = true;
            }
        }
        // Se não foi enviado operador, manter o valor existente (não atualizar)

        // Construir SQL dinamicamente - só incluir operadores se foram fornecidos
        $setParts = [
            'nome = :nome',
            'data_expiracao = :data_expiracao',
            'limite_respostas = :limite_respostas',
            'descricao = :descricao',
            'instrucoes = :instrucoes',
            'nivel = :nivel',
            'experiencia = :experiencia',
            'recompensa_moeda_ouro = :recompensa_moeda_ouro',
            'recompensa_moeda_prata = :recompensa_moeda_prata',
            'status = :status'
        ];
        
        // Processar imagem (permite null para remover)
        if (array_key_exists('imagem', $dados)) {
            $setParts[] = 'imagem = :imagem';
        }
        
        if ($atualizarOperadores) {
            $setParts[] = 'operadores = :operadores';
        }
        
        $sql = "UPDATE feedback SET " . implode(', ', $setParts) . " WHERE id = :id";

        $params = [
            'id' => $id,
            'nome' => $dados['nome'],
            'data_expiracao' => $dados['data_expiracao'],
            'limite_respostas' => (int)$dados['limite_respostas'],
            'descricao' => $dados['descricao'],
            'instrucoes' => $dados['instrucoes'],
            'nivel' => $dados['nivel'] ?? null,
            'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0,
            'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0,
            'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0,
            'status' => $dados['status'] ?? 'rascunho'
        ];
        
        // Adicionar imagem aos params apenas se estiver no array
        if (array_key_exists('imagem', $dados)) {
            $params['imagem'] = $dados['imagem'];
        }
        
        if ($atualizarOperadores) {
            $params['operadores'] = $operadorJson;
        }

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Exclui um feedback
     * 
     * @param int $id
     * @return bool
     */
    public function excluir(int $id): bool
    {
        // Soft delete - marcar como excluído ao invés de deletar
        $sql = "UPDATE feedback SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Conta o total de respostas de um feedback
     * 
     * @param int $id
     * @return int
     */
    public function contarRespostas(int $id): int
    {
        $sql = "SELECT COUNT(*) as total FROM feedback_respostas WHERE feedback_id = :feedback_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['feedback_id' => $id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($result['total'] ?? 0);
    }

    /**
     * Busca todas as perguntas de um feedback
     * 
     * @param int $feedbackId
     * @return array
     */
    public function buscarPerguntas(int $feedbackId): array
    {
        $sql = "SELECT 
                    id,
                    feedback_id,
                    pergunta,
                    descricao,
                    tipo,
                    ordem,
                    opcoes,
                    obrigatoria,
                    created_at,
                    updated_at
                FROM feedback_perguntas
                WHERE feedback_id = :feedback_id
                ORDER BY ordem ASC, id ASC";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['feedback_id' => $feedbackId]);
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
                            // Se falhar, tentar como array simples
                            $pergunta['opcoes'] = [];
                            error_log('Erro ao decodificar opções JSON para pergunta ID ' . $pergunta['id'] . ': ' . json_last_error_msg());
                        }
                    } 
                    // Se já for array, usar diretamente
                    elseif (is_array($pergunta['opcoes'])) {
                        // Já está correto
                    } 
                    else {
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
                            // Se já tem estrutura correta
                            $opcoesProcessadas[] = [
                                'id' => $opcao['id'] ?? ($index + 1),
                                'texto' => $opcao['texto'] ?? $opcao['text'] ?? (string)$opcao
                            ];
                        } elseif (is_string($opcao)) {
                            // Se for apenas string, converter para estrutura
                            $opcoesProcessadas[] = [
                                'id' => $index + 1,
                                'texto' => $opcao
                            ];
                        }
                    }
                    $pergunta['opcoes'] = $opcoesProcessadas;
                }
                
                // Converter obrigatoria para int (garantir que não seja string "0" ou "1")
                $pergunta['obrigatoria'] = isset($pergunta['obrigatoria']) ? (int)$pergunta['obrigatoria'] : 1;
            }
            unset($pergunta); // Liberar referência
            
            return $perguntas;
            
        } catch (PDOException $e) {
            error_log('Erro ao buscar perguntas: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca respostas de um feedback com paginação
     * 
     * @param int $feedbackId
     * @param int $pagina
     * @param int $porPagina
     * @param array $filtros
     * @return array
     */
    public function buscarRespostas(int $feedbackId, int $pagina = 1, int $porPagina = 10, array $filtros = []): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['fr.feedback_id = :feedback_id'];
        $params = ['feedback_id' => $feedbackId];
        
        // Filtros
        if (!empty($filtros['operador_id'])) {
            $where[] = 'a.operador_id = :operador_id';
            $params['operador_id'] = (int)$filtros['operador_id'];
        }
        
        if (!empty($filtros['data'])) {
            $where[] = 'DATE(fr.created_at) = :data';
            $params['data'] = $filtros['data'];
        }
        
        if (!empty($filtros['pesquisa'])) {
            // Busca case-insensitive no nome completo do utilizador
            $where[] = 'LOWER(CONCAT(a.nome, " ", a.apelido)) LIKE LOWER(:pesquisa_nome)';
            $pesquisaValue = '%' . trim($filtros['pesquisa']) . '%';
            $params['pesquisa_nome'] = $pesquisaValue;
        }
        
        $whereClause = implode(' AND ', $where);
        
        // Contar total (precisa do JOIN com operadores se houver filtro de operador)
        $sqlCount = "SELECT COUNT(*) as total
                     FROM feedback_respostas fr
                     INNER JOIN aplicacao a ON fr.usuario_id = a.id";
        
        // Adicionar JOIN com operadores se houver filtro de operador ou se precisar do nome do operador
        if (!empty($filtros['operador_id'])) {
            $sqlCount .= " INNER JOIN operadores o ON a.operador_id = o.id";
        }
        
        $sqlCount .= " WHERE $whereClause";
        
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];
        
        // Buscar dados
        $sql = "SELECT 
                    fr.id,
                    fr.feedback_id,
                    fr.usuario_id,
                    fr.respostas,
                    fr.status,
                    fr.created_at,
                    CONCAT(a.nome, ' ', a.apelido) as usuario_nome,
                    a.email as usuario_email,
                    a.operador_id,
                    o.nome as operador_nome
                FROM feedback_respostas fr
                INNER JOIN aplicacao a ON fr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE $whereClause
                ORDER BY fr.created_at DESC
                LIMIT :limit OFFSET :offset";
        
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $respostas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Processar JSON de respostas
        foreach ($respostas as &$resposta) {
            if (!empty($resposta['respostas'])) {
                $respostasJson = json_decode($resposta['respostas'], true);
                $resposta['respostas'] = json_last_error() === JSON_ERROR_NONE ? $respostasJson : [];
            } else {
                $resposta['respostas'] = [];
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
     * Busca estatísticas de respostas de um feedback
     * 
     * @param int $feedbackId
     * @return array
     */
    public function buscarEstatisticas(int $feedbackId): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_enviados,
                    SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) as total_concluidos,
                    SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) as total_pendentes,
                    SUM(CASE WHEN status = 'incompleto' THEN 1 ELSE 0 END) as total_incompletos
                FROM feedback_respostas
                WHERE feedback_id = :feedback_id";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['feedback_id' => $feedbackId]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'enviados' => (int)($stats['total_enviados'] ?? 0),
            'concluidos' => (int)($stats['total_concluidos'] ?? 0),
            'pendentes' => (int)($stats['total_pendentes'] ?? 0),
            'incompletos' => (int)($stats['total_incompletos'] ?? 0)
        ];
    }

    /**
     * Busca resposta específica de um usuário
     * 
     * @param int $feedbackId
     * @param int $usuarioId
     * @return array|false
     */
    public function buscarRespostaUsuario(int $feedbackId, int $usuarioId): array|false
    {
        $sql = "SELECT 
                    fr.id,
                    fr.feedback_id,
                    fr.usuario_id,
                    fr.respostas,
                    fr.status,
                    fr.created_at,
                    CONCAT(a.nome, ' ', a.apelido) as usuario_nome,
                    a.email as usuario_email,
                    a.operador_id,
                    o.nome as operador_nome
                FROM feedback_respostas fr
                INNER JOIN aplicacao a ON fr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE fr.feedback_id = :feedback_id AND fr.usuario_id = :usuario_id";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'feedback_id' => $feedbackId,
            'usuario_id' => $usuarioId
        ]);
        
        $resposta = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($resposta && !empty($resposta['respostas'])) {
            $respostasJson = json_decode($resposta['respostas'], true);
            $resposta['respostas'] = json_last_error() === JSON_ERROR_NONE ? $respostasJson : [];
        } else if ($resposta) {
            $resposta['respostas'] = [];
        }
        
        return $resposta ? $resposta : false;
    }

    /**
     * Cria uma nova pergunta
     * 
     * @param int $feedbackId
     * @param array $dados
     * @return int ID da pergunta criada
     * @throws Exception Se houver erro de validação ou banco de dados
     */
    public function criarPergunta(int $feedbackId, array $dados): int
    {
        // Validar feedback_id
        if ($feedbackId <= 0) {
            throw new Exception('ID do feedback inválido');
        }
        
        // Verificar se o feedback existe
        $sqlCheck = "SELECT id FROM feedback WHERE id = :id AND deleted_at IS NULL";
        $stmtCheck = $this->pdo->prepare($sqlCheck);
        $stmtCheck->execute(['id' => $feedbackId]);
        if (!$stmtCheck->fetch()) {
            throw new Exception('Feedback não encontrado');
        }
        
        // Validar campos obrigatórios
        if (empty($dados['pergunta']) || trim($dados['pergunta']) === '') {
            throw new Exception('O texto da pergunta é obrigatório');
        }
        
        if (empty($dados['tipo'])) {
            throw new Exception('O tipo da pergunta é obrigatório');
        }
        
        // Validar tipo
        $tiposValidos = ['selecao_multipla', 'selecao_unica', 'texto', 'avaliacao_qualidade', 'avaliacao_dificuldade'];
        if (!in_array($dados['tipo'], $tiposValidos)) {
            throw new Exception('Tipo de pergunta inválido');
        }
        
        // Buscar a maior ordem atual para esta pergunta
        $sqlOrdem = "SELECT COALESCE(MAX(ordem), 0) + 1 as nova_ordem 
                     FROM feedback_perguntas 
                     WHERE feedback_id = :feedback_id";
        $stmtOrdem = $this->pdo->prepare($sqlOrdem);
        $stmtOrdem->execute(['feedback_id' => $feedbackId]);
        $resultOrdem = $stmtOrdem->fetch(PDO::FETCH_ASSOC);
        $ordem = (int)($resultOrdem['nova_ordem'] ?? 1);
        
        // Preparar opções JSON se necessário
        $opcoesJson = null;
        if (($dados['tipo'] === 'selecao_multipla' || $dados['tipo'] === 'selecao_unica')) {
            if (!empty($dados['opcoes']) && is_array($dados['opcoes'])) {
                // Validar que as opções têm a estrutura correta
                $opcoesValidas = [];
                foreach ($dados['opcoes'] as $opcao) {
                    if (is_array($opcao) && isset($opcao['texto']) && !empty(trim($opcao['texto']))) {
                        $opcoesValidas[] = [
                            'id' => $opcao['id'] ?? null,
                            'texto' => trim($opcao['texto'])
                        ];
                    } elseif (is_string($opcao) && !empty(trim($opcao))) {
                        $opcoesValidas[] = [
                            'id' => null,
                            'texto' => trim($opcao)
                        ];
                    }
                }
                
                if (empty($opcoesValidas)) {
                    throw new Exception('Perguntas de seleção devem ter pelo menos uma opção válida');
                }
                
                // Atribuir IDs se não tiverem
                foreach ($opcoesValidas as $index => &$opcao) {
                    if ($opcao['id'] === null) {
                        $opcao['id'] = $index + 1;
                    }
                }
                unset($opcao);
                
                $opcoesJson = json_encode($opcoesValidas, JSON_UNESCAPED_UNICODE);
            } else {
                throw new Exception('Perguntas de seleção devem ter pelo menos uma opção');
            }
        }
        
        // Preparar dados para inserção
        $pergunta = trim($dados['pergunta']);
        $tipo = $dados['tipo'];
        $obrigatoria = isset($dados['obrigatoria']) ? (int)$dados['obrigatoria'] : 1;
        
        $sql = "INSERT INTO feedback_perguntas (
                    feedback_id, pergunta, descricao, tipo, ordem, opcoes, obrigatoria
                ) VALUES (
                    :feedback_id, :pergunta, :descricao, :tipo, :ordem, :opcoes, :obrigatoria
                )";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'feedback_id' => $feedbackId,
                'pergunta' => $pergunta,
                'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null,
                'tipo' => $tipo,
                'ordem' => $ordem,
                'opcoes' => $opcoesJson,
                'obrigatoria' => $obrigatoria
            ]);
            
            $perguntaId = (int)$this->pdo->lastInsertId();
            
            if ($perguntaId <= 0) {
                throw new Exception('Erro ao criar pergunta: ID não retornado');
            }
            
            return $perguntaId;
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar pergunta: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            error_log('Dados: ' . print_r([
                'feedback_id' => $feedbackId,
                'pergunta' => $pergunta,
                'tipo' => $tipo,
                'ordem' => $ordem,
                'opcoes' => $opcoesJson,
                'obrigatoria' => $obrigatoria
            ], true));
            throw new Exception('Erro ao salvar pergunta no banco de dados: ' . $e->getMessage());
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
        // Buscar opções existentes primeiro
        $sqlPergunta = "SELECT opcoes FROM feedback_perguntas WHERE id = :id";
        $stmtPergunta = $this->pdo->prepare($sqlPergunta);
        $stmtPergunta->execute(['id' => $perguntaId]);
        $perguntaAtual = $stmtPergunta->fetch(PDO::FETCH_ASSOC);
        
        // Preparar opções JSON
        $opcoesJson = null;
        if (isset($dados['tipo']) && ($dados['tipo'] === 'selecao_multipla' || $dados['tipo'] === 'selecao_unica')) {
            // Se novas opções foram fornecidas, usar elas
            if (!empty($dados['opcoes']) && is_array($dados['opcoes'])) {
                $opcoesJson = json_encode($dados['opcoes']);
            } 
            // Se não foram fornecidas novas opções, preservar as existentes
            elseif ($perguntaAtual && !empty($perguntaAtual['opcoes'])) {
                $opcoesJson = $perguntaAtual['opcoes'];
            }
        } else {
            // Se mudou para um tipo que não precisa de opções, limpar opções
            $opcoesJson = null;
        }
        
        $sql = "UPDATE feedback_perguntas SET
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
     * Atualiza apenas as opções de uma pergunta (para reordenação)
     * 
     * @param int $perguntaId
     * @param array $opcoes
     * @return bool
     */
    public function atualizarPerguntaOpcoes(int $perguntaId, array $opcoes): bool
    {
        // Converter opções para JSON
        $opcoesJson = json_encode($opcoes);
        
        $sql = "UPDATE feedback_perguntas SET opcoes = :opcoes WHERE id = :id";
        
        $params = [
            'id' => $perguntaId,
            'opcoes' => $opcoesJson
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
        $sql = "DELETE FROM feedback_perguntas WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(['id' => $perguntaId]);
    }
    
    /**
     * Reordena as perguntas de um feedback
     * 
     * @param int $feedbackId
     * @param array $novaOrdem Array com ['id' => perguntaId, 'ordem' => novaOrdem]
     * @return bool
     */
    public function reordenarPerguntas(int $feedbackId, array $novaOrdem): bool
    {
        try {
            $this->pdo->beginTransaction();
            
            foreach ($novaOrdem as $item) {
                if (!isset($item['id']) || !isset($item['ordem'])) {
                    throw new Exception('Formato inválido para reordenação');
                }
                
                $perguntaId = (int)$item['id'];
                $ordem = (int)$item['ordem'];
                
                // Verificar se a pergunta pertence ao feedback
                $sqlCheck = "SELECT id FROM feedback_perguntas WHERE id = :id AND feedback_id = :feedback_id";
                $stmtCheck = $this->pdo->prepare($sqlCheck);
                $stmtCheck->execute(['id' => $perguntaId, 'feedback_id' => $feedbackId]);
                
                if (!$stmtCheck->fetch()) {
                    throw new Exception("Pergunta ID {$perguntaId} não pertence ao feedback ID {$feedbackId}");
                }
                
                // Atualizar ordem
                $sql = "UPDATE feedback_perguntas SET ordem = :ordem WHERE id = :id";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute(['id' => $perguntaId, 'ordem' => $ordem]);
            }
            
            $this->pdo->commit();
            return true;
            
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Erro ao reordenar perguntas: ' . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Adiciona uma opção a uma pergunta
     * 
     * @param int $perguntaId
     * @param string $texto
     * @return bool
     */
    public function adicionarOpcao(int $perguntaId, string $texto): bool
    {
        // Buscar pergunta atual
        $sqlPergunta = "SELECT opcoes FROM feedback_perguntas WHERE id = :id";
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
        $sql = "UPDATE feedback_perguntas SET opcoes = :opcoes WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            'id' => $perguntaId,
            'opcoes' => json_encode($opcoes)
        ]);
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
        $sqlPergunta = "SELECT opcoes FROM feedback_perguntas WHERE id = :id";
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
        $sql = "UPDATE feedback_perguntas SET opcoes = :opcoes WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            'id' => $perguntaId,
            'opcoes' => !empty($opcoes) ? json_encode($opcoes) : null
        ]);
    }
}
