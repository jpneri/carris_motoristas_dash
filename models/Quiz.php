<?php
/**
 * Model para Quiz
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../config/database.php';

class Quiz
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Lista todos os quizzes com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais (titulo, situacao, operadora, nivel, data_publicacao)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['q.deleted_at IS NULL'];
        $params = [];

        // Aplicar filtros
        if (!empty($filtros['titulo'])) {
            $where[] = 'q.titulo LIKE :titulo';
            $params['titulo'] = '%' . $filtros['titulo'] . '%';
        }

        if (!empty($filtros['situacao'])) {
            $where[] = 'q.situacao = :situacao';
            $params['situacao'] = $filtros['situacao'];
        }

        if (!empty($filtros['operadores'])) {
            // Buscar quizzes que contenham qualquer um dos IDs de operadores
            $where[] = 'q.operadores IS NOT NULL AND q.operadores != ""';
        }

        // Filtro por operadora (ID do operador)
        if (!empty($filtros['operadora'])) {
            $operadoraFiltro = trim($filtros['operadora']);
            if ($operadoraFiltro !== '') {
                $operadorId = null;

                if (is_numeric($operadoraFiltro)) {
                    $operadorId = (int)$operadoraFiltro;
                } else {
                    $operadorId = $this->buscarOperadorIdPorNome($operadoraFiltro);
                }

                if (!empty($operadorId) && $operadorId > 0) {
                    $where[] = "JSON_CONTAINS(q.operadores, :operadora_id)";
                    $params['operadora_id'] = json_encode($operadorId);
                } else {
                    $where[] = 'q.operadores LIKE :operador_nome';
                    $params['operador_nome'] = '%' . $operadoraFiltro . '%';
                }
            }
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
                    $condicoes[] = "JSON_CONTAINS(q.operadores, :$key)";
                    $params[$key] = json_encode($operadorId);
                }
                
                if (!empty($condicoes)) {
                    // Incluir também itens onde operadores IS NULL (liberado para todos)
                    $where[] = '(' . implode(' OR ', $condicoes) . ' OR q.operadores IS NULL)';
                }
            }
        }

        if (!empty($filtros['nivel'])) {
            $where[] = 'q.nivel = :nivel';
            $params['nivel'] = $filtros['nivel'];
        }

        if (!empty($filtros['data_publicacao'])) {
            $where[] = 'DATE(q.data_publicacao) = :data_publicacao';
            $params['data_publicacao'] = $filtros['data_publicacao'];
        }

        if (!empty($filtros['data_criacao'])) {
            $where[] = 'DATE(q.created_at) = :data_criacao';
            $params['data_criacao'] = $filtros['data_criacao'];
        }

        $whereClause = implode(' AND ', $where);

        // Query para contar total
        $sqlCount = "SELECT COUNT(DISTINCT q.id) as total FROM quiz q WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];

        // Query para buscar dados com cálculo dinâmico de total_respostas
        $sql = "SELECT 
                    q.id,
                    q.titulo,
                    q.subtitulo,
                    q.descricao,
                    q.imagem,
                    q.instrucoes,
                    q.operadores,
                    q.nivel,
                    q.data_publicacao,
                    q.data_expiracao,
                    q.max_tentativas,
                    q.pontuacao_minima,
                    q.situacao,
                    COALESCE(COUNT(qr.id), 0) as total_respostas,
                    q.experiencia,
                    q.recompensa_moeda_ouro,
                    q.recompensa_moeda_prata,
                    q.created_at,
                    q.updated_at
                FROM quiz q
                LEFT JOIN quiz_respostas qr ON q.id = qr.quiz_id
                WHERE $whereClause
                GROUP BY q.id, q.titulo, q.subtitulo, q.descricao, q.imagem, q.instrucoes, 
                         q.operadores, q.nivel, q.data_publicacao, q.data_expiracao, 
                         q.max_tentativas, q.pontuacao_minima, q.situacao, q.experiencia, 
                         q.recompensa_moeda_ouro, q.recompensa_moeda_prata, q.created_at, q.updated_at
                ORDER BY q.created_at DESC, q.id DESC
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
        foreach ($dados as &$quiz) {
            // Salvar o valor do banco ANTES de sobrescrever
            $operadoresDoBanco = $quiz['operadores'] ?? null;
            
            $quiz['operadores_ids'] = [];
            $quiz['operadores'] = [];
            
            if (!empty($operadoresDoBanco)) {
                $operadoresJson = json_decode($operadoresDoBanco, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                    // Garantir que são inteiros
                    $operadoresIds = array_map('intval', array_filter($operadoresJson, 'is_numeric'));
                    $quiz['operadores_ids'] = $operadoresIds;
                    
                    // Buscar nomes dos operadores
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $quiz['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                } else {
                    // Se não for JSON válido, tentar tratar como texto separado por vírgula (compatibilidade)
                    $operadores = array_map('trim', explode(',', $operadoresDoBanco));
                    $operadoresIds = array_filter(array_map('intval', $operadores));
                    $quiz['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $quiz['operadores'] = array_column($operadoresNomes, 'nome');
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
     * Busca o ID de um operador ativo pelo nome
     *
     * @param string $nome
     * @return int|null
     */
    private function buscarOperadorIdPorNome(string $nome): ?int
    {
        try {
            $sql = "SELECT id FROM operadores WHERE LOWER(nome) = LOWER(:nome) AND ativo = 1 LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':nome' => $nome]);
            $registro = $stmt->fetch(PDO::FETCH_ASSOC);
            return $registro ? (int)$registro['id'] : null;
        } catch (PDOException $e) {
            error_log('[Quiz] buscarOperadorIdPorNome: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Busca um quiz por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        $sql = "SELECT 
                    id,
                    titulo,
                    subtitulo,
                    descricao,
                    imagem,
                    instrucoes,
                    operadores,
                    nivel,
                    data_publicacao,
                    data_expiracao,
                    max_tentativas,
                    pontuacao_minima,
                    situacao,
                    total_respostas,
                    experiencia,
                    recompensa_moeda_ouro,
                    recompensa_moeda_prata,
                    created_at,
                    updated_at
                FROM quiz
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $quiz = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($quiz) {
            // Salvar o valor do banco ANTES de sobrescrever
            $operadoresDoBanco = $quiz['operadores'] ?? null;
            
            $quiz['operadores_ids'] = [];
            $quiz['operadores'] = [];
            
            if (!empty($operadoresDoBanco)) {
                $operadoresJson = json_decode($operadoresDoBanco, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                    // Garantir que são inteiros
                    $operadoresIds = array_map('intval', array_filter($operadoresJson, 'is_numeric'));
                    $quiz['operadores_ids'] = $operadoresIds;
                    
                    // Buscar nomes dos operadores
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $quiz['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                } else {
                    // Se não for JSON válido, tentar tratar como texto separado por vírgula (compatibilidade)
                    $operadores = array_map('trim', explode(',', $operadoresDoBanco));
                    $operadoresIds = array_filter(array_map('intval', $operadores));
                    $quiz['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $quiz['operadores'] = array_column($operadoresNomes, 'nome');
                    }
                }
            }
        }

        return $quiz;
    }

    /**
     * Cria um novo quiz
     * 
     * @param array $dados
     * @return int ID do quiz criado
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
        
        $sql = "INSERT INTO quiz (
                    titulo, descricao, imagem, instrucoes, operadores, nivel,
                    data_publicacao, data_expiracao, max_tentativas,
                    pontuacao_minima, situacao, experiencia,
                    recompensa_moeda_ouro, recompensa_moeda_prata
                ) VALUES (
                    :titulo, :descricao, :imagem, :instrucoes, :operadores, :nivel,
                    :data_publicacao, :data_expiracao, :max_tentativas,
                    :pontuacao_minima, :situacao, :experiencia,
                    :recompensa_moeda_ouro, :recompensa_moeda_prata
                )";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'titulo' => $dados['titulo'],
                'descricao' => $dados['descricao'],
                'imagem' => $dados['imagem'] ?? null,
                'instrucoes' => $dados['instrucoes'] ?? null,
                'operadores' => $operadoresJson,
                'nivel' => $dados['nivel'],
                'data_publicacao' => $dados['data_publicacao'],
                'data_expiracao' => $dados['data_expiracao'],
                'max_tentativas' => (int)($dados['max_tentativas'] ?? 3),
                'pontuacao_minima' => (int)($dados['pontuacao_minima'] ?? 70),
                'situacao' => $dados['situacao'] ?? 'rascunho',
                'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0,
                'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0,
                'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0
            ]);

            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar quiz: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            error_log('Dados: ' . print_r($dados, true));
            throw $e;
        }
    }

    /**
     * Atualiza um quiz existente
     * 
     * @param int $id
     * @param array $dados
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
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
        
        // Construir SQL dinamicamente para incluir imagem apenas se fornecida
        $sql = "UPDATE quiz SET
                    titulo = :titulo,
                    descricao = :descricao,
                    instrucoes = :instrucoes,
                    operadores = :operadores,
                    nivel = :nivel,
                    data_publicacao = :data_publicacao,
                    data_expiracao = :data_expiracao,
                    max_tentativas = :max_tentativas,
                    pontuacao_minima = :pontuacao_minima,
                    situacao = :situacao,
                    experiencia = :experiencia,
                    recompensa_moeda_ouro = :recompensa_moeda_ouro,
                    recompensa_moeda_prata = :recompensa_moeda_prata";

        $params = [
            'id' => $id,
            'titulo' => $dados['titulo'],
            'descricao' => $dados['descricao'],
            'instrucoes' => $dados['instrucoes'] ?? null,
            'operadores' => $operadoresJson,
            'nivel' => $dados['nivel'],
            'data_publicacao' => $dados['data_publicacao'],
            'data_expiracao' => $dados['data_expiracao'],
            'max_tentativas' => (int)($dados['max_tentativas'] ?? 3),
            'pontuacao_minima' => (int)($dados['pontuacao_minima'] ?? 70),
            'situacao' => $dados['situacao'] ?? 'rascunho',
            'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0,
            'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0,
            'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0
        ];
        
        // Se imagem estiver definida explicitamente no array (incluindo null para remover), adicionar ao UPDATE
        if (array_key_exists('imagem', $dados)) {
            $sql .= ", imagem = :imagem";
            $params['imagem'] = $dados['imagem'];
        }
        // Se não estiver no array, não atualiza o campo (mantém o valor atual no banco)
        
        $sql .= " WHERE id = :id";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Exclui um quiz
     * 
     * @param int $id
     * @return bool
     */
    public function excluir(int $id): bool
    {
        // Soft delete - marcar como excluído ao invés de deletar
        $sql = "UPDATE quiz SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Conta o total de respostas de um quiz
     * 
     * @param int $id
     * @return int
     */
    public function contarRespostas(int $id): int
    {
        $sql = "SELECT COUNT(*) as total FROM quiz_respostas WHERE quiz_id = :quiz_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['quiz_id' => $id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($result['total'] ?? 0);
    }

    /**
     * Busca todas as perguntas de um quiz
     * 
     * @param int $quizId
     * @return array
     */
    public function buscarPerguntas(int $quizId): array
    {
        $sql = "SELECT 
                    id,
                    quiz_id,
                    pergunta,
                    descricao,
                    ordem,
                    resposta_correta,
                    opcoes_erradas,
                    obrigatoria,
                    created_at,
                    updated_at
                FROM quiz_perguntas
                WHERE quiz_id = :quiz_id
                ORDER BY ordem ASC, id ASC";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['quiz_id' => $quizId]);
            $perguntas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Processar opções erradas JSON
            foreach ($perguntas as &$pergunta) {
                if (!empty($pergunta['opcoes_erradas'])) {
                    if (is_string($pergunta['opcoes_erradas'])) {
                        $opcoesDecoded = json_decode($pergunta['opcoes_erradas'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($opcoesDecoded)) {
                            $pergunta['opcoes_erradas'] = $opcoesDecoded;
                        } else {
                            $pergunta['opcoes_erradas'] = [];
                        }
                    } elseif (!is_array($pergunta['opcoes_erradas'])) {
                        $pergunta['opcoes_erradas'] = [];
                    }
                } else {
                    $pergunta['opcoes_erradas'] = [];
                }
                
                // Converter obrigatoria para int (garantir que não seja string "0" ou "1")
                $pergunta['obrigatoria'] = isset($pergunta['obrigatoria']) ? (int)$pergunta['obrigatoria'] : 1;
            }
            unset($pergunta);
            
            return $perguntas;
            
        } catch (PDOException $e) {
            error_log('Erro ao buscar perguntas do quiz: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca respostas de um quiz com paginação
     * 
     * @param int $quizId
     * @param int $pagina
     * @param int $porPagina
     * @param array $filtros
     * @return array
     */
    public function buscarRespostas(int $quizId, int $pagina = 1, int $porPagina = 10, array $filtros = []): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['qr.quiz_id = :quiz_id'];
        $params = ['quiz_id' => $quizId];
        
        // Filtros
        if (!empty($filtros['operador_id'])) {
            $where[] = 'a.operador_id = :operador_id';
            $params['operador_id'] = (int)$filtros['operador_id'];
        }
        
        if (!empty($filtros['data'])) {
            $where[] = 'DATE(qr.created_at) = :data';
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
                     FROM quiz_respostas qr
                     INNER JOIN aplicacao a ON qr.usuario_id = a.id
                     WHERE $whereClause
                     AND qr.tentativa = (
                         SELECT MAX(tentativa)
                         FROM quiz_respostas qr2
                         WHERE qr2.quiz_id = qr.quiz_id
                         AND qr2.usuario_id = qr.usuario_id
                     )";
        
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];
        
        // Buscar dados
        $sql = "SELECT 
                    qr.id,
                    qr.quiz_id,
                    qr.usuario_id,
                    qr.respostas,
                    qr.pontuacao,
                    qr.aproveitamento,
                    qr.total_perguntas,
                    qr.total_corretas,
                    qr.tentativa,
                    qr.status,
                    qr.created_at,
                    CONCAT(a.nome, ' ', a.apelido) as usuario_nome,
                    a.email as usuario_email,
                    a.operador_id,
                    o.nome as operador_nome
                FROM quiz_respostas qr
                INNER JOIN aplicacao a ON qr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE $whereClause
                AND qr.tentativa = (
                    SELECT MAX(tentativa)
                    FROM quiz_respostas qr2
                    WHERE qr2.quiz_id = qr.quiz_id
                    AND qr2.usuario_id = qr.usuario_id
                )
                ORDER BY qr.created_at DESC
                LIMIT :limit OFFSET :offset";
        
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $respostas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Processar respostas JSON
        foreach ($respostas as &$resposta) {
            if (!empty($resposta['respostas'])) {
                $respostasJson = json_decode($resposta['respostas'], true);
                $resposta['respostas'] = json_last_error() === JSON_ERROR_NONE ? $respostasJson : [];
            } else {
                $resposta['respostas'] = [];
            }
            $resposta['aproveitamento'] = round((float)$resposta['aproveitamento'], 2);
        }
        unset($resposta);
        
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
     * Busca estatísticas básicas do quiz
     * 
     * @param int $quizId
     * @return array
     */
    public function buscarEstatisticas(int $quizId): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_enviados,
                    SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) as total_concluidos,
                    SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) as total_pendentes,
                    SUM(CASE WHEN status = 'incompleto' THEN 1 ELSE 0 END) as total_incompletos,
                    AVG(aproveitamento) as aproveitamento_medio
                FROM quiz_respostas
                WHERE quiz_id = :quiz_id
                AND tentativa = (
                    SELECT MAX(tentativa)
                    FROM quiz_respostas qr2
                    WHERE qr2.quiz_id = quiz_respostas.quiz_id
                    AND qr2.usuario_id = quiz_respostas.usuario_id
                )";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['quiz_id' => $quizId]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'enviados' => (int)($stats['total_enviados'] ?? 0),
            'concluidos' => (int)($stats['total_concluidos'] ?? 0),
            'pendentes' => (int)($stats['total_pendentes'] ?? 0),
            'incompletos' => (int)($stats['total_incompletos'] ?? 0),
            'aproveitamento_medio' => round((float)($stats['aproveitamento_medio'] ?? 0), 2)
        ];
    }

    /**
     * Busca estatísticas gerais do quiz para o relatório
     * 
     * @param int $quizId
     * @return array
     */
    public function buscarEstatisticasRelatorio(int $quizId): array
    {
        // Buscar dados do quiz para pegar pontuacao_minima
        $quiz = $this->buscarPorId($quizId);
        $pontuacaoMinima = $quiz ? (int)($quiz['pontuacao_minima'] ?? 70) : 70;
        
        // Total de usuários únicos que responderam
        $sqlTotalUsuarios = "SELECT COUNT(DISTINCT usuario_id) as total
                            FROM quiz_respostas
                            WHERE quiz_id = :quiz_id";
        
        $stmtTotal = $this->pdo->prepare($sqlTotalUsuarios);
        $stmtTotal->execute(['quiz_id' => $quizId]);
        $totalUsuarios = (int)$stmtTotal->fetch()['total'];
        
        // Total de respostas concluídas (última tentativa de cada usuário)
        $sqlConcluidos = "SELECT COUNT(*) as total
                          FROM quiz_respostas qr1
                          WHERE qr1.quiz_id = :quiz_id
                            AND qr1.status = 'concluido'
                            AND qr1.tentativa = (
                                SELECT MAX(tentativa)
                                FROM quiz_respostas qr2
                                WHERE qr2.quiz_id = qr1.quiz_id
                                AND qr2.usuario_id = qr1.usuario_id
                            )";
        
        $stmtConcluidos = $this->pdo->prepare($sqlConcluidos);
        $stmtConcluidos->execute(['quiz_id' => $quizId]);
        $totalConcluidos = (int)$stmtConcluidos->fetch()['total'];
        
        // Aproveitamento médio geral
        $sqlAproveitamento = "SELECT AVG(aproveitamento) as aproveitamento_medio
                              FROM quiz_respostas qr1
                              WHERE qr1.quiz_id = :quiz_id
                                AND qr1.status = 'concluido'
                                AND qr1.tentativa = (
                                    SELECT MAX(tentativa)
                                    FROM quiz_respostas qr2
                                    WHERE qr2.quiz_id = qr1.quiz_id
                                    AND qr2.usuario_id = qr1.usuario_id
                                )";
        
        $stmtAproveitamento = $this->pdo->prepare($sqlAproveitamento);
        $stmtAproveitamento->execute(['quiz_id' => $quizId]);
        $aproveitamentoMedio = (float)$stmtAproveitamento->fetch()['aproveitamento_medio'];
        
        // Taxa de conclusão (concluídos / total de usuários únicos)
        $taxaConclusao = $totalUsuarios > 0 ? round(($totalConcluidos / $totalUsuarios) * 100, 2) : 0;
        
        // Usuários certificados (atingiram pontuação mínima na última tentativa)
        $sqlCertificados = "SELECT COUNT(DISTINCT usuario_id) as total
                            FROM quiz_respostas qr1
                            WHERE qr1.quiz_id = :quiz_id
                              AND qr1.status = 'concluido'
                              AND qr1.aproveitamento >= :pontuacao_minima
                              AND qr1.tentativa = (
                                  SELECT MAX(tentativa)
                                  FROM quiz_respostas qr2
                                  WHERE qr2.quiz_id = qr1.quiz_id
                                  AND qr2.usuario_id = qr1.usuario_id
                              )";
        
        $stmtCertificados = $this->pdo->prepare($sqlCertificados);
        $stmtCertificados->execute([
            'quiz_id' => $quizId,
            'pontuacao_minima' => $pontuacaoMinima
        ]);
        $totalCertificados = (int)$stmtCertificados->fetch()['total'];
        
        return [
            'aproveitamento_medio' => round($aproveitamentoMedio, 2),
            'taxa_conclusao' => $taxaConclusao,
            'certificados' => $totalCertificados,
            'total_usuarios' => $totalUsuarios,
            'total_concluidos' => $totalConcluidos
        ];
    }

    /**
     * Busca desempenho por operador
     * 
     * @param int $quizId
     * @return array
     */
    public function buscarDesempenhoPorOperador(int $quizId): array
    {
        $sql = "SELECT 
                    o.id as operador_id,
                    o.nome as operador_nome,
                    COUNT(DISTINCT qr.usuario_id) as participantes_concluintes,
                    AVG(qr.aproveitamento) as aproveitamento_medio
                FROM quiz_respostas qr
                INNER JOIN aplicacao a ON qr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE qr.quiz_id = :quiz_id 
                    AND qr.status = 'concluido'
                    AND qr.tentativa = (
                        SELECT MAX(tentativa) 
                        FROM quiz_respostas 
                        WHERE quiz_id = qr.quiz_id 
                        AND usuario_id = qr.usuario_id
                    )
                GROUP BY o.id, o.nome
                ORDER BY o.nome ASC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['quiz_id' => $quizId]);
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Formatar aproveitamento médio
        foreach ($resultados as &$resultado) {
            $resultado['aproveitamento_medio'] = round((float)$resultado['aproveitamento_medio'], 2);
            $resultado['participantes_concluintes'] = (int)$resultado['participantes_concluintes'];
        }
        unset($resultado);
        
        return $resultados;
    }

    /**
     * Busca distribuição de notas para o relatório
     * 
     * @param int $quizId
     * @return array
     */
    public function buscarDistribuicaoNotas(int $quizId): array
    {
        // Primeiro, contar o total de respostas concluídas (última tentativa de cada usuário)
        $sqlTotal = "SELECT COUNT(DISTINCT CONCAT(usuario_id, '-', (
            SELECT MAX(tentativa)
            FROM quiz_respostas qr2
            WHERE qr2.quiz_id = qr1.quiz_id
            AND qr2.usuario_id = qr1.usuario_id
        ))) as total
        FROM quiz_respostas qr1
        WHERE qr1.quiz_id = :quiz_id
        AND qr1.status = 'concluido'";
        
        $stmtTotal = $this->pdo->prepare($sqlTotal);
        $stmtTotal->execute(['quiz_id' => $quizId]);
        $totalResult = $stmtTotal->fetch(PDO::FETCH_ASSOC);
        $totalGeral = (int)($totalResult['total'] ?? 0);
        
        if ($totalGeral === 0) {
            return [];
        }
        
        // Buscar distribuição por faixa
        $sql = "SELECT 
                    CASE 
                        WHEN aproveitamento >= 81 THEN '81-100'
                        WHEN aproveitamento >= 61 THEN '61-80'
                        WHEN aproveitamento >= 41 THEN '41-60'
                        WHEN aproveitamento >= 21 THEN '21-40'
                        ELSE '0-20'
                    END as faixa,
                    COUNT(*) as total
                FROM quiz_respostas qr1
                WHERE qr1.quiz_id = :quiz_id
                    AND qr1.status = 'concluido'
                    AND qr1.tentativa = (
                        SELECT MAX(tentativa)
                        FROM quiz_respostas qr2
                        WHERE qr2.quiz_id = qr1.quiz_id
                        AND qr2.usuario_id = qr1.usuario_id
                    )
                GROUP BY faixa
                ORDER BY 
                    CASE faixa
                        WHEN '81-100' THEN 1
                        WHEN '61-80' THEN 2
                        WHEN '41-60' THEN 3
                        WHEN '21-40' THEN 4
                        WHEN '0-20' THEN 5
                    END";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['quiz_id' => $quizId]);
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Formatar resultados e calcular percentual
        $distribuicao = [];
        foreach ($resultados as $resultado) {
            $total = (int)$resultado['total'];
            $percentual = $totalGeral > 0 ? round(($total / $totalGeral) * 100, 2) : 0;
            
            $distribuicao[] = [
                'faixa' => $resultado['faixa'],
                'total' => $total,
                'percentual' => $percentual
            ];
        }
        
        return $distribuicao;
    }

    /**
     * Busca acerto por pergunta para o relatório
     * 
     * @param int $quizId
     * @return array
     */
    public function buscarAcertoPorPergunta(int $quizId): array
    {
        // Buscar todas as perguntas do quiz
        $perguntas = $this->buscarPerguntas($quizId);
        
        if (empty($perguntas)) {
            return [];
        }
        
        // Buscar todas as respostas do quiz
        $sqlRespostas = "SELECT respostas, total_corretas, total_perguntas
                        FROM quiz_respostas
                        WHERE quiz_id = :quiz_id
                        AND status = 'concluido'
                        AND tentativa = (
                            SELECT MAX(tentativa)
                            FROM quiz_respostas qr2
                            WHERE qr2.quiz_id = quiz_respostas.quiz_id
                            AND qr2.usuario_id = quiz_respostas.usuario_id
                        )";
        
        $stmtRespostas = $this->pdo->prepare($sqlRespostas);
        $stmtRespostas->execute(['quiz_id' => $quizId]);
        $respostas = $stmtRespostas->fetchAll(PDO::FETCH_ASSOC);
        
        $totalRespostas = count($respostas);
        
        if ($totalRespostas === 0) {
            return [];
        }
        
        // Processar acertos por pergunta
        $acertosPorPergunta = [];
        
        foreach ($perguntas as $pergunta) {
            $perguntaId = $pergunta['id'];
            $obrigatoria = isset($pergunta['obrigatoria']) ? (bool)$pergunta['obrigatoria'] : true;
            
            $respostaCorreta = trim(strtolower($pergunta['resposta_correta']));
            $acertos = 0;
            $totalRespostasPergunta = 0;
            
            foreach ($respostas as $resposta) {
                $respostasJson = json_decode($resposta['respostas'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($respostasJson)) {
                    $respostaUsuario = isset($respostasJson[$perguntaId]) ? trim(strtolower($respostasJson[$perguntaId])) : null;
                    
                    if ($respostaUsuario !== null) {
                        $totalRespostasPergunta++;
                        if ($respostaUsuario === $respostaCorreta) {
                            $acertos++;
                        }
                    }
                }
            }
            
            $percentualAcerto = $totalRespostasPergunta > 0 ? round(($acertos / $totalRespostasPergunta) * 100, 2) : 0;
            
            $acertosPorPergunta[] = [
                'pergunta_id' => $perguntaId,
                'pergunta' => $pergunta['pergunta'],
                'total_respostas' => $totalRespostasPergunta,
                'acertos' => $acertos,
                'percentual_acerto' => $percentualAcerto,
                'obrigatoria' => $obrigatoria
            ];
        }
        
        // Ordenar por percentual de acerto (maior primeiro)
        usort($acertosPorPergunta, function($a, $b) {
            return $b['percentual_acerto'] <=> $a['percentual_acerto'];
        });
        
        return $acertosPorPergunta;
    }

    /**
     * Busca resposta específica de um usuário
     * 
     * @param int $quizId
     * @param int $usuarioId
     * @param int|null $tentativa
     * @return array|false
     */
    public function buscarRespostaUsuario(int $quizId, int $usuarioId, ?int $tentativa = null): array|false
    {
        $where = 'qr.quiz_id = :quiz_id AND qr.usuario_id = :usuario_id';
        $params = [
            'quiz_id' => $quizId,
            'usuario_id' => $usuarioId
        ];
        
        if ($tentativa !== null) {
            $where .= ' AND qr.tentativa = :tentativa';
            $params['tentativa'] = $tentativa;
        } else {
            // Buscar última tentativa
            $where .= ' AND qr.tentativa = (
                SELECT MAX(tentativa)
                FROM quiz_respostas
                WHERE quiz_id = qr.quiz_id
                AND usuario_id = qr.usuario_id
            )';
        }
        
        $sql = "SELECT 
                    qr.id,
                    qr.quiz_id,
                    qr.usuario_id,
                    qr.respostas,
                    qr.pontuacao,
                    qr.aproveitamento,
                    qr.total_perguntas,
                    qr.total_corretas,
                    qr.tentativa,
                    qr.status,
                    qr.created_at,
                    CONCAT(a.nome, ' ', a.apelido) as usuario_nome,
                    a.email as usuario_email,
                    a.operador_id,
                    o.nome as operador_nome
                FROM quiz_respostas qr
                INNER JOIN aplicacao a ON qr.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE $where
                LIMIT 1";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        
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
     * @param int $quizId
     * @param array $dados
     * @return int ID da pergunta criada
     * @throws Exception Se houver erro de validação ou banco de dados
     */
    public function criarPergunta(int $quizId, array $dados): int
    {
        // Validar quiz_id
        if ($quizId <= 0) {
            throw new Exception('ID do quiz inválido');
        }
        
        // Verificar se o quiz existe
        $sqlCheck = "SELECT id FROM quiz WHERE id = :id AND deleted_at IS NULL";
        $stmtCheck = $this->pdo->prepare($sqlCheck);
        $stmtCheck->execute(['id' => $quizId]);
        if (!$stmtCheck->fetch()) {
            throw new Exception('Quiz não encontrado');
        }
        
        // Validar campos obrigatórios
        if (empty($dados['pergunta']) || trim($dados['pergunta']) === '') {
            throw new Exception('O texto da pergunta é obrigatório');
        }
        
        if (empty($dados['resposta_correta']) || trim($dados['resposta_correta']) === '') {
            throw new Exception('A resposta correta é obrigatória');
        }
        
        // Processar opções erradas
        $opcoesErradasJson = null;
        if (!empty($dados['opcoes_erradas']) && is_array($dados['opcoes_erradas'])) {
            // Filtrar opções vazias
            $opcoesErradas = array_filter(array_map('trim', $dados['opcoes_erradas']), function($opcao) {
                return !empty($opcao);
            });
            if (!empty($opcoesErradas)) {
                $opcoesErradasJson = json_encode(array_values($opcoesErradas));
            }
        }
        
        // Determinar ordem (última ordem + 1)
        $sqlOrdem = "SELECT COALESCE(MAX(ordem), 0) + 1 as nova_ordem FROM quiz_perguntas WHERE quiz_id = :quiz_id";
        $stmtOrdem = $this->pdo->prepare($sqlOrdem);
        $stmtOrdem->execute(['quiz_id' => $quizId]);
        $ordem = (int)$stmtOrdem->fetch()['nova_ordem'];
        
        $sql = "INSERT INTO quiz_perguntas (
                    quiz_id,
                    pergunta,
                    descricao,
                    ordem,
                    resposta_correta,
                    opcoes_erradas,
                    obrigatoria
                ) VALUES (
                    :quiz_id,
                    :pergunta,
                    :descricao,
                    :ordem,
                    :resposta_correta,
                    :opcoes_erradas,
                    :obrigatoria
                )";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'quiz_id' => $quizId,
                'pergunta' => trim($dados['pergunta']),
                'descricao' => !empty($dados['descricao']) ? trim($dados['descricao']) : null,
                'ordem' => $ordem,
                'resposta_correta' => trim($dados['resposta_correta']),
                'opcoes_erradas' => $opcoesErradasJson,
                'obrigatoria' => isset($dados['obrigatoria']) ? (int)$dados['obrigatoria'] : 1
            ]);
            
            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar pergunta do quiz: ' . $e->getMessage());
            throw new Exception('Erro ao criar pergunta: ' . $e->getMessage());
        }
    }

    /**
     * Atualiza uma pergunta existente
     * 
     * @param int $perguntaId
     * @param array $dados
     * @return bool
     * @throws Exception Se houver erro de validação ou banco de dados
     */
    public function atualizarPergunta(int $perguntaId, array $dados): bool
    {
        if ($perguntaId <= 0) {
            throw new Exception('ID da pergunta inválido');
        }
        
        // Validar campos obrigatórios se fornecidos
        if (isset($dados['pergunta']) && (empty($dados['pergunta']) || trim($dados['pergunta']) === '')) {
            throw new Exception('O texto da pergunta não pode estar vazio');
        }
        
        // Permitir string vazia para remover resposta correta (será salva como '' no banco)
        // A validação de obrigatoriedade será feita em outro momento (ex: ao salvar o quiz)
        // Não validar aqui para permitir remoção temporária da resposta correta
        
        // Processar opções erradas
        $opcoesErradasJson = null;
        if (isset($dados['opcoes_erradas'])) {
            if (is_array($dados['opcoes_erradas'])) {
                $opcoesErradas = array_filter(array_map('trim', $dados['opcoes_erradas']), function($opcao) {
                    return !empty($opcao);
                });
                if (!empty($opcoesErradas)) {
                    $opcoesErradasJson = json_encode(array_values($opcoesErradas));
                }
            } else {
                $opcoesErradasJson = null;
            }
        }
        
        $campos = [];
        $params = ['id' => $perguntaId];
        
        if (isset($dados['pergunta'])) {
            $campos[] = 'pergunta = :pergunta';
            $params['pergunta'] = trim($dados['pergunta']);
        }
        
        if (isset($dados['descricao'])) {
            $campos[] = 'descricao = :descricao';
            $params['descricao'] = !empty($dados['descricao']) ? trim($dados['descricao']) : null;
        }
        
        if (isset($dados['ordem'])) {
            $campos[] = 'ordem = :ordem';
            $params['ordem'] = (int)$dados['ordem'];
        }
        
        if (isset($dados['resposta_correta'])) {
            $campos[] = 'resposta_correta = :resposta_correta';
            // Se for null, usar string vazia (campo é NOT NULL no banco)
            // Caso contrário, fazer trim
            $params['resposta_correta'] = $dados['resposta_correta'] === null ? '' : trim($dados['resposta_correta']);
        }
        
        if (isset($dados['opcoes_erradas'])) {
            $campos[] = 'opcoes_erradas = :opcoes_erradas';
            $params['opcoes_erradas'] = $opcoesErradasJson;
        }
        
        if (isset($dados['obrigatoria'])) {
            $campos[] = 'obrigatoria = :obrigatoria';
            $params['obrigatoria'] = (int)$dados['obrigatoria'];
        }
        
        if (empty($campos)) {
            return true; // Nada para atualizar
        }
        
        $sql = "UPDATE quiz_perguntas SET " . implode(', ', $campos) . " WHERE id = :id";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar pergunta do quiz: ' . $e->getMessage());
            throw new Exception('Erro ao atualizar pergunta: ' . $e->getMessage());
        }
    }

    /**
     * Exclui uma pergunta
     * 
     * @param int $perguntaId
     * @return bool
     * @throws Exception Se houver erro
     */
    public function excluirPergunta(int $perguntaId): bool
    {
        if ($perguntaId <= 0) {
            throw new Exception('ID da pergunta inválido');
        }
        
        $sql = "DELETE FROM quiz_perguntas WHERE id = :id";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $perguntaId]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao excluir pergunta do quiz: ' . $e->getMessage());
            throw new Exception('Erro ao excluir pergunta: ' . $e->getMessage());
        }
    }
}

