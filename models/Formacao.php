<?php
/**
 * Model para Formações
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Formacao
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Verifica se a tabela formacao existe
     * 
     * @return bool
     */
    private function tabelaExiste(): bool
    {
        try {
            // Tentar fazer uma query simples na tabela para verificar se existe
            $stmt = $this->pdo->query("SELECT 1 FROM formacao LIMIT 1");
            return true;
        } catch (PDOException $e) {
            $errorCode = $e->getCode();
            $errorMessage = $e->getMessage();
            
            // Verificar se é erro de tabela não encontrada
            $isTableNotFound = (
                $errorCode == '42S02' || 
                strpos($errorMessage, "doesn't exist") !== false ||
                strpos($errorMessage, "Base table or view not found") !== false
            );
            
            if ($isTableNotFound) {
                error_log('Tabela formacao não existe. Erro: ' . $errorMessage . ' (Código: ' . $errorCode . ')');
                return false;
            }
            
            // Se for outro erro, logar mas assumir que a tabela existe (pode ser erro de permissão, etc)
            error_log('Erro ao verificar existência da tabela formacao (assumindo que existe): ' . $errorMessage . ' (Código: ' . $errorCode . ')');
            return true; // Assumir que existe para não bloquear por outros erros
        }
    }

    /**
     * Lista todas as formações com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais (nome, status, operador, data_criacao)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     * @throws PDOException Se houver erro no banco de dados
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        // Verificar se a tabela existe antes de tentar usá-la
        if (!$this->tabelaExiste()) {
            throw new PDOException("Tabela 'formacao' não encontrada", '42S02');
        }

        $offset = ($pagina - 1) * $porPagina;
        $where = ['f.deleted_at IS NULL'];
        $params = [];

        // Aplicar filtros (usar alias 'f' para formacao)
        if (!empty($filtros['nome'])) {
            $where[] = 'f.nome LIKE :nome';
            $params['nome'] = '%' . $filtros['nome'] . '%';
        }

        if (!empty($filtros['status'])) {
            $where[] = 'f.status = :status';
            $params['status'] = $filtros['status'];
        }

        if (!empty($filtros['operador'])) {
            $where[] = 'f.operadores IS NOT NULL AND f.operadores != ""';
        }

        // Filtro por operadores_ids (para admin-operador)
        if (!empty($filtros['operadores_ids']) && is_array($filtros['operadores_ids'])) {
            $operadoresIds = array_map('intval', array_filter($filtros['operadores_ids'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                // Filtrar formações que têm pelo menos um dos operadores especificados no JSON
                // O campo operadores é um JSON array, então usamos JSON_SEARCH
                // JSON_SEARCH precisa do valor como string, então vamos construir a condição diretamente
                $conditions = [];
                foreach ($operadoresIds as $operadorId) {
                    // Verificar se o operador_id está no array JSON usando JSON_SEARCH
                    // JSON_SEARCH retorna o caminho se encontrar, ou NULL se não encontrar
                    // Usar o valor diretamente na query (já validado como int)
                    $conditions[] = "(f.operadores IS NOT NULL AND JSON_SEARCH(f.operadores, 'one', '$operadorId') IS NOT NULL)";
                }
                if (!empty($conditions)) {
                    $where[] = '(' . implode(' OR ', $conditions) . ')';
                }
            }
        }

        if (!empty($filtros['data_criacao'])) {
            $where[] = 'DATE(f.created_at) = :data_criacao';
            $params['data_criacao'] = $filtros['data_criacao'];
        }

        $whereClause = implode(' AND ', $where);

        // Query para contar total (usar alias 'f' para formacao)
        $sqlCount = "SELECT COUNT(*) as total FROM formacao f WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];

        // Montar SQL com todas as colunas (a tabela já existe com todas as colunas)
        // Usar alias 'f' para formacao para evitar ambiguidade
        $campos = [
            'f.id', 
            'f.nome', 
            'f.categoria_id',
            'f.imagem',
            'f.descricao',
            'f.data_expiracao',
            'f.limite_inscricoes',
            'f.operadores', 
            'f.status', 
            'f.recompensa_valor',
            'f.recompensa_moeda',
            'f.valor_maximo_ganhar',
            'f.minimo_acerto_requerido',
            'f.prazo_resposta',
            'f.recompensa_moeda_quiz',
            'f.created_at', 
            'f.updated_at'
        ];
        
        // Query para buscar dados com contagem de inscritos e nome da categoria
        // Usar subqueries em vez de JOIN para evitar ambiguidade
        $sql = "SELECT " . implode(', ', $campos) . ",
                    COALESCE((
                        SELECT COUNT(*) 
                        FROM formacao_inscricao fi_sub 
                        WHERE fi_sub.formacao_id = f.id 
                        AND fi_sub.deleted_at IS NULL
                    ), 0) as inscritos_count,
                    (SELECT cf_sub.nome 
                     FROM categorias_formacao cf_sub 
                     WHERE cf_sub.id = f.categoria_id 
                     LIMIT 1) as categoria_nome
                FROM formacao f
                WHERE $whereClause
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

        // Processar operadores
        foreach ($dados as &$formacao) {
            $operadoresDoBanco = $formacao['operadores'] ?? null;
            
            $formacao['operadores_ids'] = [];
            $formacao['operadores_nomes'] = [];
            
            if (!empty($operadoresDoBanco)) {
                $operadoresJson = json_decode($operadoresDoBanco, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                    $operadoresIds = array_map('intval', array_filter($operadoresJson, 'is_numeric'));
                    $formacao['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $formacao['operadores_nomes'] = array_column($operadoresNomes, 'nome');
                    }
                }
            }
        }

        $totalPaginas = $porPagina > 0 ? max(1, ceil($total / $porPagina)) : 1;

        return [
            'dados' => $dados,
            'total' => $total,
            'pagina' => $pagina,
            'total_paginas' => $totalPaginas,
            'por_pagina' => $porPagina
        ];
    }

    /**
     * Busca uma formação por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        // Buscar formação com todos os campos necessários
        $sql = "SELECT 
                    id,
                    nome,
                    categoria_id,
                    imagem,
                    descricao,
                    data_expiracao,
                    limite_inscricoes,
                    operadores,
                    status,
                    recompensa_valor,
                    recompensa_moeda,
                    valor_maximo_ganhar,
                    minimo_acerto_requerido,
                    prazo_resposta,
                    recompensa_moeda_quiz,
                    created_at,
                    updated_at
                FROM formacao
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $formacao = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($formacao) {
            // Garantir que categoria_id seja retornado como número ou null (não string vazia)
            if (isset($formacao['categoria_id'])) {
                $formacao['categoria_id'] = $formacao['categoria_id'] === '' || $formacao['categoria_id'] === null 
                    ? null 
                    : (int)$formacao['categoria_id'];
            }
            // Processar operadores
            $operadoresDoBanco = $formacao['operadores'] ?? null;
            
            $formacao['operadores_ids'] = [];
            $formacao['operadores_nomes'] = [];
            
            if (!empty($operadoresDoBanco)) {
                $operadoresJson = json_decode($operadoresDoBanco, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                    $operadoresIds = array_map('intval', array_filter($operadoresJson, 'is_numeric'));
                    $formacao['operadores_ids'] = $operadoresIds;
                    
                    if (!empty($operadoresIds)) {
                        $ids = implode(',', $operadoresIds);
                        $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                        $stmtOps = $this->pdo->query($sqlOps);
                        $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                        $formacao['operadores_nomes'] = array_column($operadoresNomes, 'nome');
                    }
                }
            }
            
        }

        return $formacao;
    }

    /**
     * Cria uma nova formação
     * 
     * @param array $dados
     * @return int ID da formação criada
     */
    public function criar(array $dados): int
    {
        // Converter array de IDs de operadores para JSON
        $operadoresJson = null;
        if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
            $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadoresJson = json_encode($operadoresIds);
            }
        }
        
        // Criar formação com todos os campos do formulário
        $sql = "INSERT INTO formacao (
                    nome, categoria_id, imagem, descricao, data_expiracao, limite_inscricoes, 
                    operadores, status, recompensa_valor, recompensa_moeda, 
                    valor_maximo_ganhar, minimo_acerto_requerido, prazo_resposta, recompensa_moeda_quiz
                ) VALUES (
                    :nome, :categoria_id, :imagem, :descricao, :data_expiracao, :limite_inscricoes,
                    :operadores, :status, :recompensa_valor, :recompensa_moeda,
                    :valor_maximo_ganhar, :minimo_acerto_requerido, :prazo_resposta, :recompensa_moeda_quiz
                )";
        
        $params = [
            'nome' => $dados['nome'],
            'categoria_id' => isset($dados['categoria_id']) ? (int)$dados['categoria_id'] : null,
            'imagem' => $dados['imagem'] ?? null,
            'descricao' => $dados['descricao'] ?? '',
            'data_expiracao' => $dados['data_expiracao'],
            'limite_inscricoes' => isset($dados['limite_inscricoes']) ? (int)$dados['limite_inscricoes'] : 0,
            'operadores' => $operadoresJson,
            'status' => $dados['status'] ?? 'rascunho',
            'recompensa_valor' => isset($dados['recompensa_valor']) ? (int)$dados['recompensa_valor'] : 0,
            'recompensa_moeda' => $dados['recompensa_moeda'] ?? null,
            'valor_maximo_ganhar' => isset($dados['valor_maximo_ganhar']) ? (int)$dados['valor_maximo_ganhar'] : 0,
            'minimo_acerto_requerido' => isset($dados['minimo_acerto_requerido']) ? (int)$dados['minimo_acerto_requerido'] : 0,
            'prazo_resposta' => isset($dados['prazo_resposta']) ? (int)$dados['prazo_resposta'] : 0,
            'recompensa_moeda_quiz' => $dados['recompensa_moeda_quiz'] ?? null
        ];

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro ao criar formação: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Atualiza uma formação existente
     * 
     * @param int $id
     * @param array $dados
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
    {
        // Converter array de IDs de operadores para JSON
        $operadoresJson = null;
        if (isset($dados['operadores'])) {
            if (is_array($dados['operadores']) && !empty($dados['operadores'])) {
                $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                if (!empty($operadoresIds)) {
                    $operadoresJson = json_encode($operadoresIds);
                }
            } elseif ($dados['operadores'] === null || $dados['operadores'] === '') {
                $operadoresJson = null;
            }
        }

        $campos = [];
        $params = ['id' => $id];

        if (isset($dados['nome'])) {
            $campos[] = 'nome = :nome';
            $params['nome'] = $dados['nome'];
        }
        if (isset($dados['categoria_id'])) {
            $campos[] = 'categoria_id = :categoria_id';
            $params['categoria_id'] = (int)$dados['categoria_id'];
        }
        // Processar imagem (permite null para remover)
        if (array_key_exists('imagem', $dados)) {
            $campos[] = 'imagem = :imagem';
            $params['imagem'] = $dados['imagem'];
        }
        // Processar descricao (permite null ou string vazia)
        if (array_key_exists('descricao', $dados)) {
            $campos[] = 'descricao = :descricao';
            $params['descricao'] = isset($dados['descricao']) && trim($dados['descricao']) !== '' 
                ? trim($dados['descricao']) 
                : '';
        }
        if (isset($dados['data_expiracao'])) {
            $campos[] = 'data_expiracao = :data_expiracao';
            $params['data_expiracao'] = $dados['data_expiracao'];
        }
        if (isset($dados['limite_inscricoes'])) {
            $campos[] = 'limite_inscricoes = :limite_inscricoes';
            $params['limite_inscricoes'] = (int)$dados['limite_inscricoes'];
        }
        if (isset($operadoresJson)) {
            $campos[] = 'operadores = :operadores';
            $params['operadores'] = $operadoresJson;
        }
        if (isset($dados['status'])) {
            $campos[] = 'status = :status';
            $params['status'] = $dados['status'];
        }
        if (isset($dados['recompensa_valor'])) {
            $campos[] = 'recompensa_valor = :recompensa_valor';
            $params['recompensa_valor'] = (int)$dados['recompensa_valor'];
        }
        // Processar recompensa_moeda (permite null)
        if (array_key_exists('recompensa_moeda', $dados)) {
            $campos[] = 'recompensa_moeda = :recompensa_moeda';
            $params['recompensa_moeda'] = $dados['recompensa_moeda'] !== null && trim($dados['recompensa_moeda']) !== '' 
                ? trim($dados['recompensa_moeda']) 
                : null;
        }
        if (isset($dados['valor_maximo_ganhar'])) {
            $campos[] = 'valor_maximo_ganhar = :valor_maximo_ganhar';
            $params['valor_maximo_ganhar'] = (int)$dados['valor_maximo_ganhar'];
        }
        if (isset($dados['minimo_acerto_requerido'])) {
            $campos[] = 'minimo_acerto_requerido = :minimo_acerto_requerido';
            $params['minimo_acerto_requerido'] = (int)$dados['minimo_acerto_requerido'];
        }
        if (isset($dados['prazo_resposta'])) {
            $campos[] = 'prazo_resposta = :prazo_resposta';
            $params['prazo_resposta'] = (int)$dados['prazo_resposta'];
        }
        // Processar recompensa_moeda_quiz (permite null)
        if (array_key_exists('recompensa_moeda_quiz', $dados)) {
            $campos[] = 'recompensa_moeda_quiz = :recompensa_moeda_quiz';
            $params['recompensa_moeda_quiz'] = $dados['recompensa_moeda_quiz'] !== null && trim($dados['recompensa_moeda_quiz']) !== '' 
                ? trim($dados['recompensa_moeda_quiz']) 
                : null;
        }

        if (empty($campos)) {
            return false;
        }

        $campos[] = 'updated_at = CURRENT_TIMESTAMP';

        $sql = "UPDATE formacao SET " . implode(', ', $campos) . " WHERE id = :id AND deleted_at IS NULL";

        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro ao atualizar formação: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Exclui uma formação (soft delete)
     * 
     * @param int $id
     * @return bool
     */
    public function excluir(int $id): bool
    {
        $sql = "UPDATE formacao SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL";

        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro ao excluir formação: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Busca módulos de uma formação
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarModulos(int $formacaoId): array
    {
        $sql = "SELECT 
                    id,
                    formacao_id,
                    titulo,
                    ordem,
                    created_at,
                    updated_at
                FROM formacao_modulo
                WHERE formacao_id = :formacao_id AND deleted_at IS NULL
                ORDER BY ordem ASC, id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['formacao_id' => $formacaoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cria um novo módulo
     * 
     * @param int $formacaoId
     * @param array $dados
     * @return int ID do módulo criado
     */
    public function criarModulo(int $formacaoId, array $dados): int
    {
        // Buscar próxima ordem
        $sqlOrdem = "SELECT COALESCE(MAX(ordem), 0) + 1 as proxima_ordem 
                     FROM formacao_modulo 
                     WHERE formacao_id = :formacao_id AND deleted_at IS NULL";
        $stmtOrdem = $this->pdo->prepare($sqlOrdem);
        $stmtOrdem->execute(['formacao_id' => $formacaoId]);
        $proximaOrdem = (int)$stmtOrdem->fetch()['proxima_ordem'];

        $sql = "INSERT INTO formacao_modulo (formacao_id, titulo, ordem) 
                VALUES (:formacao_id, :titulo, :ordem)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'formacao_id' => $formacaoId,
            'titulo' => $dados['titulo'],
            'ordem' => $proximaOrdem
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Atualiza um módulo
     * 
     * @param int $moduloId
     * @param array $dados
     * @return bool
     */
    public function atualizarModulo(int $moduloId, array $dados): bool
    {
        $campos = [];
        $params = ['id' => $moduloId];

        if (isset($dados['titulo'])) {
            $campos[] = 'titulo = :titulo';
            $params['titulo'] = $dados['titulo'];
        }
        if (isset($dados['ordem'])) {
            $campos[] = 'ordem = :ordem';
            $params['ordem'] = (int)$dados['ordem'];
        }

        if (empty($campos)) {
            return false;
        }

        $campos[] = 'updated_at = CURRENT_TIMESTAMP';

        $sql = "UPDATE formacao_modulo SET " . implode(', ', $campos) . " 
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Exclui um módulo (soft delete)
     * Também exclui (soft delete) todas as aulas vinculadas ao módulo
     * 
     * @param int $moduloId
     * @return array ['success' => bool, 'message' => string, 'aulas_excluidas' => int]
     */
    public function excluirModulo(int $moduloId): array
    {
        error_log("[EXCLUIR MODULO MODEL] Iniciando exclusão do módulo ID: {$moduloId}");
        
        try {
            // Verificar se o módulo existe e não está excluído
            $sqlCheck = "SELECT id, formacao_id, titulo, deleted_at
                        FROM formacao_modulo 
                        WHERE id = :id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(['id' => $moduloId]);
            $modulo = $stmtCheck->fetch(PDO::FETCH_ASSOC);
            
            error_log("[EXCLUIR MODULO MODEL] Módulo encontrado: " . json_encode($modulo));
            
            if (!$modulo) {
                error_log("[EXCLUIR MODULO MODEL] Módulo não encontrado no banco");
                return [
                    'success' => false,
                    'message' => 'Módulo não encontrado',
                    'aulas_excluidas' => 0
                ];
            }
            
            if ($modulo['deleted_at'] !== null) {
                error_log("[EXCLUIR MODULO MODEL] Módulo já está excluído (deleted_at: {$modulo['deleted_at']})");
                return [
                    'success' => false,
                    'message' => 'Módulo já foi excluído anteriormente',
                    'aulas_excluidas' => 0
                ];
            }
            
            // Contar aulas vinculadas antes de excluir
            $sqlCountAulas = "SELECT COUNT(*) as total 
                             FROM formacao_aula 
                             WHERE modulo_id = :modulo_id AND deleted_at IS NULL";
            $stmtCountAulas = $this->pdo->prepare($sqlCountAulas);
            $stmtCountAulas->execute(['modulo_id' => $moduloId]);
            $resultAulas = $stmtCountAulas->fetch(PDO::FETCH_ASSOC);
            $totalAulas = (int)$resultAulas['total'];
            
            error_log("[EXCLUIR MODULO MODEL] Total de aulas vinculadas: {$totalAulas}");
            
            // Iniciar transação
            $this->pdo->beginTransaction();
            error_log("[EXCLUIR MODULO MODEL] Transação iniciada");
            
            try {
                // Soft delete das aulas vinculadas
                if ($totalAulas > 0) {
                    $sqlDeleteAulas = "UPDATE formacao_aula 
                                      SET deleted_at = CURRENT_TIMESTAMP 
                                      WHERE modulo_id = :modulo_id AND deleted_at IS NULL";
                    $stmtDeleteAulas = $this->pdo->prepare($sqlDeleteAulas);
                    $stmtDeleteAulas->execute(['modulo_id' => $moduloId]);
                    $aulasExcluidas = $stmtDeleteAulas->rowCount();
                    error_log("[EXCLUIR MODULO MODEL] Aulas excluídas: {$aulasExcluidas}");
                }
                
                // Soft delete do módulo
                $sql = "UPDATE formacao_modulo 
                        SET deleted_at = CURRENT_TIMESTAMP 
                        WHERE id = :id AND deleted_at IS NULL";
                $stmt = $this->pdo->prepare($sql);
                error_log("[EXCLUIR MODULO MODEL] Executando SQL: {$sql} com id: {$moduloId}");
                $stmt->execute(['id' => $moduloId]);
                $rowsAffected = $stmt->rowCount();
                error_log("[EXCLUIR MODULO MODEL] Linhas afetadas no UPDATE: {$rowsAffected}");
                
                // Verificar se o módulo foi realmente excluído
                if ($rowsAffected === 0) {
                    error_log("[EXCLUIR MODULO MODEL] Nenhuma linha afetada, fazendo rollback");
                    $this->pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Módulo não pôde ser excluído (nenhuma linha afetada)',
                        'aulas_excluidas' => 0
                    ];
                }
                
                // Commit da transação
                $this->pdo->commit();
                error_log("[EXCLUIR MODULO MODEL] Transação commitada com sucesso");
                
                $mensagem = 'Módulo excluído com sucesso';
                if ($totalAulas > 0) {
                    $mensagem .= " (junto com {$totalAulas} aula(s) vinculada(s))";
                }
                
                return [
                    'success' => true,
                    'message' => $mensagem,
                    'aulas_excluidas' => $totalAulas
                ];
                
            } catch (Exception $e) {
                error_log("[EXCLUIR MODULO MODEL] Erro na transação: " . $e->getMessage());
                error_log("[EXCLUIR MODULO MODEL] Stack trace: " . $e->getTraceAsString());
                $this->pdo->rollBack();
                throw $e;
            }
            
        } catch (PDOException $e) {
            error_log("[EXCLUIR MODULO MODEL] PDOException: " . $e->getMessage());
            error_log("[EXCLUIR MODULO MODEL] SQL State: " . $e->getCode());
            return [
                'success' => false,
                'message' => 'Erro ao excluir módulo: ' . $e->getMessage(),
                'aulas_excluidas' => 0
            ];
        } catch (Exception $e) {
            error_log("[EXCLUIR MODULO MODEL] Exception: " . $e->getMessage());
            error_log("[EXCLUIR MODULO MODEL] Stack trace: " . $e->getTraceAsString());
            return [
                'success' => false,
                'message' => 'Erro ao excluir módulo: ' . $e->getMessage(),
                'aulas_excluidas' => 0
            ];
        }
    }

    /**
     * Reordena módulos
     * 
     * @param int $formacaoId
     * @param array $modulosIds Array de IDs na ordem desejada
     * @return bool
     */
    public function reordenarModulos(int $formacaoId, array $modulosIds): bool
    {
        $this->pdo->beginTransaction();
        try {
            foreach ($modulosIds as $ordem => $moduloId) {
                $sql = "UPDATE formacao_modulo SET ordem = :ordem 
                        WHERE id = :id AND formacao_id = :formacao_id AND deleted_at IS NULL";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    'ordem' => $ordem + 1,
                    'id' => (int)$moduloId,
                    'formacao_id' => $formacaoId
                ]);
            }
            $this->pdo->commit();
            return true;
        } catch (Exception $e) {
            $this->pdo->rollBack();
            error_log('Erro ao reordenar módulos: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca aulas de um módulo
     * 
     * @param int $moduloId
     * @return array
     */
    public function buscarAulas(int $moduloId): array
    {
        $sql = "SELECT 
                    id,
                    modulo_id,
                    titulo,
                    tempo_estudo,
                    introducao,
                    ordem,
                    created_at,
                    updated_at
                FROM formacao_aula
                WHERE modulo_id = :modulo_id AND deleted_at IS NULL
                ORDER BY ordem ASC, id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['modulo_id' => $moduloId]);
        $aulas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Buscar arquivos de cada aula
        foreach ($aulas as &$aula) {
            $aula['videos'] = $this->buscarArquivosAula($aula['id'], 'video');
            $aula['anexos'] = $this->buscarArquivosAula($aula['id'], 'anexo');
        }

        return $aulas;
    }

    /**
     * Busca arquivos de uma aula
     * 
     * @param int $aulaId
     * @param string $tipo 'video' ou 'anexo'
     * @return array
     */
    public function buscarArquivosAula(int $aulaId, string $tipo): array
    {
        $sql = "SELECT id, nome, caminho, tipo
                FROM formacao_aula_arquivo
                WHERE aula_id = :aula_id AND tipo = :tipo AND deleted_at IS NULL
                ORDER BY id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'aula_id' => $aulaId,
            'tipo' => $tipo
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cria uma nova aula
     * 
     * @param int $moduloId
     * @param array $dados
     * @return int ID da aula criada
     */
    public function criarAula(int $moduloId, array $dados): int
    {
        // Buscar próxima ordem
        $sqlOrdem = "SELECT COALESCE(MAX(ordem), 0) + 1 as proxima_ordem 
                     FROM formacao_aula 
                     WHERE modulo_id = :modulo_id AND deleted_at IS NULL";
        $stmtOrdem = $this->pdo->prepare($sqlOrdem);
        $stmtOrdem->execute(['modulo_id' => $moduloId]);
        $proximaOrdem = (int)$stmtOrdem->fetch()['proxima_ordem'];

        $sql = "INSERT INTO formacao_aula (modulo_id, titulo, tempo_estudo, introducao, ordem) 
                VALUES (:modulo_id, :titulo, :tempo_estudo, :introducao, :ordem)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'modulo_id' => $moduloId,
            'titulo' => $dados['titulo'],
            'tempo_estudo' => isset($dados['tempo_estudo']) ? (int)$dados['tempo_estudo'] : 0,
            'introducao' => $dados['introducao'] ?? '',
            'ordem' => $proximaOrdem
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Atualiza uma aula
     * 
     * @param int $aulaId
     * @param array $dados
     * @return bool
     */
    public function atualizarAula(int $aulaId, array $dados): bool
    {
        $campos = [];
        $params = ['id' => $aulaId];

        if (isset($dados['titulo'])) {
            $campos[] = 'titulo = :titulo';
            $params['titulo'] = $dados['titulo'];
        }
        if (isset($dados['tempo_estudo'])) {
            $campos[] = 'tempo_estudo = :tempo_estudo';
            $params['tempo_estudo'] = (int)$dados['tempo_estudo'];
        }
        if (isset($dados['introducao'])) {
            $campos[] = 'introducao = :introducao';
            $params['introducao'] = $dados['introducao'];
        }
        if (isset($dados['ordem'])) {
            $campos[] = 'ordem = :ordem';
            $params['ordem'] = (int)$dados['ordem'];
        }

        if (empty($campos)) {
            return false;
        }

        $campos[] = 'updated_at = CURRENT_TIMESTAMP';

        $sql = "UPDATE formacao_aula SET " . implode(', ', $campos) . " 
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Exclui uma aula (soft delete)
     * Também exclui (soft delete) todos os arquivos vinculados à aula
     * 
     * @param int $aulaId
     * @return array ['success' => bool, 'message' => string, 'arquivos_excluidos' => int]
     */
    public function excluirAula(int $aulaId): array
    {
        error_log("[EXCLUIR AULA MODEL] Iniciando exclusão da aula ID: {$aulaId}");
        
        try {
            // Verificar se a aula existe e não está excluída
            $sqlCheck = "SELECT id, modulo_id, titulo, deleted_at
                        FROM formacao_aula 
                        WHERE id = :id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(['id' => $aulaId]);
            $aula = $stmtCheck->fetch(PDO::FETCH_ASSOC);
            
            error_log("[EXCLUIR AULA MODEL] Aula encontrada: " . json_encode($aula));
            
            if (!$aula) {
                error_log("[EXCLUIR AULA MODEL] Aula não encontrada no banco");
                return [
                    'success' => false,
                    'message' => 'Aula não encontrada',
                    'arquivos_excluidos' => 0
                ];
            }
            
            if ($aula['deleted_at'] !== null) {
                error_log("[EXCLUIR AULA MODEL] Aula já está excluída (deleted_at: {$aula['deleted_at']})");
                return [
                    'success' => false,
                    'message' => 'Aula já foi excluída anteriormente',
                    'arquivos_excluidos' => 0
                ];
            }
            
            // Contar arquivos vinculados antes de excluir
            $sqlCountArquivos = "SELECT COUNT(*) as total 
                               FROM formacao_aula_arquivo 
                               WHERE aula_id = :aula_id AND deleted_at IS NULL";
            $stmtCountArquivos = $this->pdo->prepare($sqlCountArquivos);
            $stmtCountArquivos->execute(['aula_id' => $aulaId]);
            $resultArquivos = $stmtCountArquivos->fetch(PDO::FETCH_ASSOC);
            $totalArquivos = (int)$resultArquivos['total'];
            
            error_log("[EXCLUIR AULA MODEL] Total de arquivos vinculados: {$totalArquivos}");
            
            // Iniciar transação
            $this->pdo->beginTransaction();
            error_log("[EXCLUIR AULA MODEL] Transação iniciada");
            
            try {
                // Soft delete dos arquivos vinculados
                if ($totalArquivos > 0) {
                    $sqlDeleteArquivos = "UPDATE formacao_aula_arquivo 
                                        SET deleted_at = CURRENT_TIMESTAMP 
                                        WHERE aula_id = :aula_id AND deleted_at IS NULL";
                    $stmtDeleteArquivos = $this->pdo->prepare($sqlDeleteArquivos);
                    $stmtDeleteArquivos->execute(['aula_id' => $aulaId]);
                    $arquivosExcluidos = $stmtDeleteArquivos->rowCount();
                    error_log("[EXCLUIR AULA MODEL] Arquivos excluídos: {$arquivosExcluidos}");
                }
                
                // Soft delete da aula
                $sql = "UPDATE formacao_aula 
                        SET deleted_at = CURRENT_TIMESTAMP 
                        WHERE id = :id AND deleted_at IS NULL";
                $stmt = $this->pdo->prepare($sql);
                error_log("[EXCLUIR AULA MODEL] Executando SQL: {$sql} com id: {$aulaId}");
                $stmt->execute(['id' => $aulaId]);
                $rowsAffected = $stmt->rowCount();
                error_log("[EXCLUIR AULA MODEL] Linhas afetadas no UPDATE: {$rowsAffected}");
                
                // Verificar se a aula foi realmente excluída
                if ($rowsAffected === 0) {
                    error_log("[EXCLUIR AULA MODEL] Nenhuma linha afetada, fazendo rollback");
                    $this->pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Aula não pôde ser excluída (nenhuma linha afetada)',
                        'arquivos_excluidos' => 0
                    ];
                }
                
                // Commit da transação
                $this->pdo->commit();
                error_log("[EXCLUIR AULA MODEL] Transação commitada com sucesso");
                
                $mensagem = 'Aula excluída com sucesso';
                if ($totalArquivos > 0) {
                    $mensagem .= " (junto com {$totalArquivos} arquivo(s) vinculado(s))";
                }
                
                return [
                    'success' => true,
                    'message' => $mensagem,
                    'arquivos_excluidos' => $totalArquivos
                ];
                
            } catch (Exception $e) {
                error_log("[EXCLUIR AULA MODEL] Erro na transação: " . $e->getMessage());
                error_log("[EXCLUIR AULA MODEL] Stack trace: " . $e->getTraceAsString());
                $this->pdo->rollBack();
                throw $e;
            }
            
        } catch (PDOException $e) {
            error_log("[EXCLUIR AULA MODEL] PDOException: " . $e->getMessage());
            error_log("[EXCLUIR AULA MODEL] SQL State: " . $e->getCode());
            return [
                'success' => false,
                'message' => 'Erro ao excluir aula: ' . $e->getMessage(),
                'arquivos_excluidos' => 0
            ];
        } catch (Exception $e) {
            error_log("[EXCLUIR AULA MODEL] Exception: " . $e->getMessage());
            error_log("[EXCLUIR AULA MODEL] Stack trace: " . $e->getTraceAsString());
            return [
                'success' => false,
                'message' => 'Erro ao excluir aula: ' . $e->getMessage(),
                'arquivos_excluidos' => 0
            ];
        }
    }

    /**
     * Adiciona arquivo a uma aula
     * 
     * @param int $aulaId
     * @param string $tipo 'video' ou 'anexo'
     * @param string $nome
     * @param string $caminho
     * @return int ID do arquivo criado
     */
    public function adicionarArquivoAula(int $aulaId, string $tipo, string $nome, string $caminho): int
    {
        $sql = "INSERT INTO formacao_aula_arquivo (aula_id, tipo, nome, caminho) 
                VALUES (:aula_id, :tipo, :nome, :caminho)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'aula_id' => $aulaId,
            'tipo' => $tipo,
            'nome' => $nome,
            'caminho' => $caminho
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Remove arquivo de uma aula
     * 
     * @param int $arquivoId
     * @return bool
     */
    /**
     * Busca um arquivo por ID
     * 
     * @param int $arquivoId
     * @return array|null
     */
    public function buscarArquivoPorId(int $arquivoId): ?array
    {
        $sql = "SELECT id, aula_id, tipo, nome, caminho, created_at, updated_at
                FROM formacao_aula_arquivo
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $arquivoId]);
        $arquivo = $stmt->fetch(PDO::FETCH_ASSOC);

        return $arquivo ?: null;
    }

    public function removerArquivoAula(int $arquivoId): bool
    {
        // Hard delete - remover permanentemente do banco de dados
        $sql = "DELETE FROM formacao_aula_arquivo WHERE id = :id";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(['id' => $arquivoId]);
    }

    /**
     * Busca perguntas do quiz de uma formação
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarPerguntasQuiz(int $formacaoId): array
    {
        $sql = "SELECT 
                    id,
                    formacao_id,
                    pergunta,
                    resposta_correta,
                    opcoes_erradas,
                    ordem,
                    created_at,
                    updated_at
                FROM formacao_quiz_pergunta
                WHERE formacao_id = :formacao_id AND deleted_at IS NULL
                ORDER BY ordem ASC, id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['formacao_id' => $formacaoId]);
        $perguntas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Processar opcoes_erradas (JSON)
        foreach ($perguntas as &$pergunta) {
            if (!empty($pergunta['opcoes_erradas'])) {
                $opcoesData = json_decode($pergunta['opcoes_erradas'], true);
                // Verificar se é o formato novo (com metadado) ou antigo (array simples)
                if (is_array($opcoesData) && isset($opcoesData['opcoes']) && is_array($opcoesData['opcoes'])) {
                    // Formato novo: {"opcoes": [...], "posicao_correta": 0}
                    $pergunta['opcoes_erradas'] = $opcoesData['opcoes'];
                    $pergunta['posicao_resposta_correta'] = isset($opcoesData['posicao_correta']) ? (int)$opcoesData['posicao_correta'] : 0;
                } else {
                    // Formato antigo: array simples
                    $pergunta['opcoes_erradas'] = is_array($opcoesData) ? $opcoesData : [];
                    $pergunta['posicao_resposta_correta'] = 0;
                }
            } else {
                $pergunta['opcoes_erradas'] = [];
                $pergunta['posicao_resposta_correta'] = 0;
            }
        }

        return $perguntas;
    }

    /**
     * Cria uma nova pergunta de quiz
     * 
     * @param int $formacaoId
     * @param array $dados
     * @return int ID da pergunta criada
     */
    public function criarPerguntaQuiz(int $formacaoId, array $dados): int
    {
        // Buscar próxima ordem
        $sqlOrdem = "SELECT COALESCE(MAX(ordem), 0) + 1 as proxima_ordem 
                     FROM formacao_quiz_pergunta 
                     WHERE formacao_id = :formacao_id AND deleted_at IS NULL";
        $stmtOrdem = $this->pdo->prepare($sqlOrdem);
        $stmtOrdem->execute(['formacao_id' => $formacaoId]);
        $proximaOrdem = (int)$stmtOrdem->fetch()['proxima_ordem'];

        $opcoesErradasJson = null;
        if (!empty($dados['opcoes_erradas']) && is_array($dados['opcoes_erradas'])) {
            // Armazenar posição como metadado no JSON
            $posicaoCorreta = isset($dados['posicao_resposta_correta']) ? (int)$dados['posicao_resposta_correta'] : 0;
            $opcoesData = [
                'opcoes' => $dados['opcoes_erradas'],
                'posicao_correta' => $posicaoCorreta
            ];
            $opcoesErradasJson = json_encode($opcoesData);
        }

        $sql = "INSERT INTO formacao_quiz_pergunta (formacao_id, pergunta, resposta_correta, opcoes_erradas, ordem) 
                VALUES (:formacao_id, :pergunta, :resposta_correta, :opcoes_erradas, :ordem)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'formacao_id' => $formacaoId,
            'pergunta' => $dados['pergunta'],
            'resposta_correta' => $dados['resposta_correta'] ?? null,
            'opcoes_erradas' => $opcoesErradasJson,
            'ordem' => $proximaOrdem
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Atualiza uma pergunta de quiz
     * 
     * @param int $perguntaId
     * @param array $dados
     * @return bool
     */
    public function atualizarPerguntaQuiz(int $perguntaId, array $dados): bool
    {
        $campos = [];
        $params = ['id' => $perguntaId];

        if (isset($dados['pergunta'])) {
            $campos[] = 'pergunta = :pergunta';
            $params['pergunta'] = $dados['pergunta'];
        }
        if (isset($dados['resposta_correta'])) {
            $campos[] = 'resposta_correta = :resposta_correta';
            $params['resposta_correta'] = $dados['resposta_correta'];
        }
        if (isset($dados['opcoes_erradas'])) {
            if (is_array($dados['opcoes_erradas'])) {
                // Armazenar posição como metadado no JSON
                $posicaoCorreta = isset($dados['posicao_resposta_correta']) ? (int)$dados['posicao_resposta_correta'] : 0;
                $opcoesData = [
                    'opcoes' => $dados['opcoes_erradas'],
                    'posicao_correta' => $posicaoCorreta
                ];
                $opcoesErradasJson = json_encode($opcoesData);
            } else {
                $opcoesErradasJson = null;
            }
            $campos[] = 'opcoes_erradas = :opcoes_erradas';
            $params['opcoes_erradas'] = $opcoesErradasJson;
        } elseif (isset($dados['posicao_resposta_correta'])) {
            // Se apenas a posição mudou, precisamos manter as opções existentes e atualizar o metadado
            $sqlSelect = "SELECT opcoes_erradas FROM formacao_quiz_pergunta WHERE id = :id AND deleted_at IS NULL";
            $stmtSelect = $this->pdo->prepare($sqlSelect);
            $stmtSelect->execute(['id' => $perguntaId]);
            $atual = $stmtSelect->fetch(PDO::FETCH_ASSOC);
            
            if ($atual && !empty($atual['opcoes_erradas'])) {
                $opcoesData = json_decode($atual['opcoes_erradas'], true);
                if (is_array($opcoesData) && isset($opcoesData['opcoes'])) {
                    $opcoesData['posicao_correta'] = (int)$dados['posicao_resposta_correta'];
                } else {
                    $opcoesData = [
                        'opcoes' => is_array($opcoesData) ? $opcoesData : [],
                        'posicao_correta' => (int)$dados['posicao_resposta_correta']
                    ];
                }
                $campos[] = 'opcoes_erradas = :opcoes_erradas';
                $params['opcoes_erradas'] = json_encode($opcoesData);
            }
        }
        if (isset($dados['ordem'])) {
            $campos[] = 'ordem = :ordem';
            $params['ordem'] = (int)$dados['ordem'];
        }

        if (empty($campos)) {
            return false;
        }

        $campos[] = 'updated_at = CURRENT_TIMESTAMP';

        $sql = "UPDATE formacao_quiz_pergunta SET " . implode(', ', $campos) . " 
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Exclui uma pergunta de quiz (soft delete)
     * Também exclui (soft delete) todas as opções vinculadas à pergunta
     * 
     * @param int $perguntaId
     * @return array ['success' => bool, 'message' => string, 'opcoes_excluidas' => int]
     */
    public function excluirPerguntaQuiz(int $perguntaId): array
    {
        error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Iniciando exclusão da pergunta ID: {$perguntaId}");
        
        try {
            // Verificar se a pergunta existe e não está excluída
            $sqlCheck = "SELECT id, formacao_id, pergunta, deleted_at
                        FROM formacao_quiz_pergunta 
                        WHERE id = :id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(['id' => $perguntaId]);
            $pergunta = $stmtCheck->fetch(PDO::FETCH_ASSOC);
            
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Pergunta encontrada: " . json_encode($pergunta));
            
            if (!$pergunta) {
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Pergunta não encontrada no banco");
                return [
                    'success' => false,
                    'message' => 'Pergunta não encontrada',
                    'opcoes_excluidas' => 0
                ];
            }
            
            if ($pergunta['deleted_at'] !== null) {
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Pergunta já está excluída (deleted_at: {$pergunta['deleted_at']})");
                return [
                    'success' => false,
                    'message' => 'Pergunta já foi excluída anteriormente',
                    'opcoes_excluidas' => 0
                ];
            }
            
            // As opções erradas são armazenadas como JSON na mesma tabela
            // Não há tabela separada de opções, então não precisamos excluir opções separadamente
            $totalOpcoes = 0;
            
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Opções são armazenadas como JSON na mesma tabela");
            
            // Iniciar transação
            $this->pdo->beginTransaction();
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Transação iniciada");
            
            try {
                
                // Soft delete da pergunta
                $sql = "UPDATE formacao_quiz_pergunta 
                        SET deleted_at = CURRENT_TIMESTAMP 
                        WHERE id = :id AND deleted_at IS NULL";
                $stmt = $this->pdo->prepare($sql);
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Executando SQL: {$sql} com id: {$perguntaId}");
                $stmt->execute(['id' => $perguntaId]);
                $rowsAffected = $stmt->rowCount();
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Linhas afetadas no UPDATE: {$rowsAffected}");
                
                // Verificar se a pergunta foi realmente excluída
                if ($rowsAffected === 0) {
                    error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Nenhuma linha afetada, fazendo rollback");
                    $this->pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Pergunta não pôde ser excluída (nenhuma linha afetada)',
                        'opcoes_excluidas' => 0
                    ];
                }
                
                // Commit da transação
                $this->pdo->commit();
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Transação commitada com sucesso");
                
                return [
                    'success' => true,
                    'message' => 'Pergunta excluída com sucesso',
                    'opcoes_excluidas' => 0
                ];
                
            } catch (Exception $e) {
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Erro na transação: " . $e->getMessage());
                error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Stack trace: " . $e->getTraceAsString());
                $this->pdo->rollBack();
                throw $e;
            }
            
        } catch (PDOException $e) {
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] PDOException: " . $e->getMessage());
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] SQL State: " . $e->getCode());
            return [
                'success' => false,
                'message' => 'Erro ao excluir pergunta: ' . $e->getMessage(),
                'opcoes_excluidas' => 0
            ];
        } catch (Exception $e) {
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Exception: " . $e->getMessage());
            error_log("[EXCLUIR PERGUNTA QUIZ MODEL] Stack trace: " . $e->getTraceAsString());
            return [
                'success' => false,
                'message' => 'Erro ao excluir pergunta: ' . $e->getMessage(),
                'opcoes_excluidas' => 0
            ];
        }
    }

    /**
     * Busca estatísticas de uma formação
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarEstatisticas(int $formacaoId): array
    {
        $sql = "SELECT 
                    COUNT(CASE WHEN status = 'cursando' THEN 1 END) as cursando,
                    COUNT(CASE WHEN status = 'avaliacao' THEN 1 END) as avaliacao,
                    COUNT(CASE WHEN status = 'concluido' THEN 1 END) as concluidos
                FROM formacao_inscricao
                WHERE formacao_id = :formacao_id AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['formacao_id' => $formacaoId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Busca respostas de uma formação
     * 
     * @param int $formacaoId
     * @param int $pagina
     * @param int $porPagina
     * @param array $filtros
     * @return array
     */
    public function buscarRespostas(int $formacaoId, int $pagina = 1, int $porPagina = 10, array $filtros = []): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['fi.formacao_id = :formacao_id', 'fi.deleted_at IS NULL'];
        $params = ['formacao_id' => $formacaoId];

        if (!empty($filtros['operador_id'])) {
            $where[] = 'u.operador_id = :operador_id';
            $params['operador_id'] = (int)$filtros['operador_id'];
        }

        if (!empty($filtros['data'])) {
            $where[] = 'DATE(fi.created_at) = :data';
            $params['data'] = $filtros['data'];
        }

        if (!empty($filtros['pesquisa'])) {
            $where[] = '(u.nome LIKE :pesquisa OR u.email LIKE :pesquisa)';
            $params['pesquisa'] = '%' . $filtros['pesquisa'] . '%';
        }

        $whereClause = implode(' AND ', $where);

        // Contar total
        $sqlCount = "SELECT COUNT(*) as total 
                     FROM formacao_inscricao fi
                     INNER JOIN aplicacao u ON fi.usuario_id = u.id
                     WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];

        // Buscar dados
        $sql = "SELECT 
                    fi.id,
                    fi.usuario_id,
                    u.nome as usuario_nome,
                    u.email as usuario_email,
                    o.nome as operador_nome,
                    fi.status,
                    fi.aproveitamento,
                    fi.created_at
                FROM formacao_inscricao fi
                INNER JOIN aplicacao u ON fi.usuario_id = u.id
                LEFT JOIN operadores o ON u.operador_id = o.id
                WHERE $whereClause
                ORDER BY fi.created_at DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $totalPaginas = $porPagina > 0 ? max(1, ceil($total / $porPagina)) : 1;

        return [
            'dados' => $dados,
            'total' => $total,
            'pagina' => $pagina,
            'total_paginas' => $totalPaginas,
            'por_pagina' => $porPagina
        ];
    }

    /**
     * Busca inscritos de uma formação
     * 
     * @param int $formacaoId
     * @param int $pagina
     * @param int $porPagina
     * @param array $filtros
     * @return array
     */
    public function buscarInscritos(int $formacaoId, int $pagina = 1, int $porPagina = 10, array $filtros = []): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['fi.formacao_id = :formacao_id', 'fi.deleted_at IS NULL'];
        $params = ['formacao_id' => $formacaoId];

        if (!empty($filtros['operador_id'])) {
            $where[] = 'u.operador_id = :operador_id';
            $params['operador_id'] = (int)$filtros['operador_id'];
        }

        if (!empty($filtros['status'])) {
            $where[] = 'fi.status = :status';
            $params['status'] = $filtros['status'];
        }

        if (!empty($filtros['pesquisa'])) {
            $where[] = '(u.nome LIKE :pesquisa OR u.email LIKE :pesquisa)';
            $params['pesquisa'] = '%' . $filtros['pesquisa'] . '%';
        }

        $whereClause = implode(' AND ', $where);

        // Contar total
        $sqlCount = "SELECT COUNT(*) as total 
                     FROM formacao_inscricao fi
                     INNER JOIN aplicacao u ON fi.usuario_id = u.id
                     WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch()['total'];

        // Buscar dados
        $sql = "SELECT 
                    fi.id,
                    fi.usuario_id,
                    u.nome,
                    u.email,
                    o.nome as operador_nome,
                    fi.status,
                    fi.progresso_atual,
                    fi.progresso_total,
                    fi.aproveitamento,
                    fi.created_at
                FROM formacao_inscricao fi
                INNER JOIN aplicacao u ON fi.usuario_id = u.id
                LEFT JOIN operadores o ON u.operador_id = o.id
                WHERE $whereClause
                ORDER BY fi.created_at DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $totalPaginas = $porPagina > 0 ? max(1, ceil($total / $porPagina)) : 1;

        return [
            'dados' => $dados,
            'total' => $total,
            'pagina' => $pagina,
            'total_paginas' => $totalPaginas,
            'por_pagina' => $porPagina,
            'paginacao' => [
                'total' => $total,
                'pagina' => $pagina,
                'total_paginas' => $totalPaginas
            ]
        ];
    }

    /**
     * Detalhe de respostas de uma inscrição de formação
     *
     * @param int $inscricaoId
     * @return array|null
     */
    public function buscarDetalheResposta(int $inscricaoId): ?array
    {
        $sqlCabecalho = "SELECT 
                            fi.id AS inscricao_id,
                            fi.formacao_id,
                            fi.usuario_id,
                            u.nome AS usuario_nome,
                            u.email AS usuario_email,
                            o.nome AS operador_nome,
                            fi.status,
                            fi.aproveitamento,
                            fi.created_at AS enviado_em
                         FROM formacao_inscricao fi
                         INNER JOIN aplicacao u ON fi.usuario_id = u.id
                         LEFT JOIN operadores o ON u.operador_id = o.id
                         WHERE fi.id = :inscricao_id AND fi.deleted_at IS NULL
                         LIMIT 1";

        $stmt = $this->pdo->prepare($sqlCabecalho);
        $stmt->execute(['inscricao_id' => $inscricaoId]);
        $cabecalho = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$cabecalho) {
            return null;
        }

        $sqlRespostas = "SELECT 
                            fr.id,
                            fr.pergunta_id,
                            fq.pergunta,
                            fr.resposta_texto,
                            fr.correta,
                            fr.pontuacao,
                            fr.created_at
                         FROM formacao_respostas fr
                         LEFT JOIN formacao_quiz_pergunta fq ON fq.id = fr.pergunta_id AND fq.deleted_at IS NULL
                         WHERE fr.inscricao_id = :inscricao_id AND fr.deleted_at IS NULL
                         ORDER BY fr.created_at ASC, fr.id ASC";

        $stmtR = $this->pdo->prepare($sqlRespostas);
        $stmtR->execute(['inscricao_id' => $inscricaoId]);
        $respostas = $stmtR->fetchAll(PDO::FETCH_ASSOC);

        return [
            'cabecalho' => $cabecalho,
            'respostas' => $respostas
        ];
    }

    /**
     * Busca estatísticas gerais da formação para o relatório
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarEstatisticasRelatorio(int $formacaoId): array
    {
        // Total de inscrições concluídas
        $sqlConcluidos = "SELECT COUNT(*) as total
                         FROM formacao_inscricao
                         WHERE formacao_id = :formacao_id 
                         AND status = 'concluido'
                         AND deleted_at IS NULL";
        
        $stmtConcluidos = $this->pdo->prepare($sqlConcluidos);
        $stmtConcluidos->execute(['formacao_id' => $formacaoId]);
        $totalConcluidos = (int)$stmtConcluidos->fetch()['total'];
        
        // Total de inscrições
        $sqlTotal = "SELECT COUNT(*) as total
                    FROM formacao_inscricao
                    WHERE formacao_id = :formacao_id
                    AND deleted_at IS NULL";
        
        $stmtTotal = $this->pdo->prepare($sqlTotal);
        $stmtTotal->execute(['formacao_id' => $formacaoId]);
        $totalInscritos = (int)$stmtTotal->fetch()['total'];
        
        // Aproveitamento médio (apenas concluídos)
        $sqlAproveitamento = "SELECT AVG(aproveitamento) as aproveitamento_medio
                             FROM formacao_inscricao
                             WHERE formacao_id = :formacao_id
                             AND status = 'concluido'
                             AND aproveitamento IS NOT NULL
                             AND deleted_at IS NULL";
        
        $stmtAproveitamento = $this->pdo->prepare($sqlAproveitamento);
        $stmtAproveitamento->execute(['formacao_id' => $formacaoId]);
        $aproveitamentoMedio = round((float)($stmtAproveitamento->fetch()['aproveitamento_medio'] ?? 0), 2);
        
        // Taxa de conclusão
        $taxaConclusao = $totalInscritos > 0 ? round(($totalConcluidos / $totalInscritos) * 100, 2) : 0;
        
        // Certificados (aproveitamento >= 70% e status concluido)
        $sqlCertificados = "SELECT COUNT(*) as total
                           FROM formacao_inscricao
                           WHERE formacao_id = :formacao_id
                           AND status = 'concluido'
                           AND aproveitamento >= 70
                           AND deleted_at IS NULL";
        
        $stmtCertificados = $this->pdo->prepare($sqlCertificados);
        $stmtCertificados->execute(['formacao_id' => $formacaoId]);
        $totalCertificados = (int)$stmtCertificados->fetch()['total'];
        
        return [
            'aproveitamento_medio' => $aproveitamentoMedio,
            'taxa_conclusao' => $taxaConclusao,
            'certificados' => $totalCertificados,
            'total_inscritos' => $totalInscritos,
            'total_concluidos' => $totalConcluidos
        ];
    }

    /**
     * Busca distribuição de notas para o relatório
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarDistribuicaoNotas(int $formacaoId): array
    {
        $sql = "SELECT 
                    CASE 
                        WHEN aproveitamento >= 81 THEN '81-100'
                        WHEN aproveitamento >= 61 THEN '61-80'
                        WHEN aproveitamento >= 41 THEN '41-60'
                        WHEN aproveitamento >= 21 THEN '21-40'
                        ELSE '0-20'
                    END as faixa,
                    COUNT(*) as total
                FROM formacao_inscricao
                WHERE formacao_id = :formacao_id
                AND status = 'concluido'
                AND aproveitamento IS NOT NULL
                AND deleted_at IS NULL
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
        $stmt->execute(['formacao_id' => $formacaoId]);
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Contar total para calcular percentual
        $sqlTotal = "SELECT COUNT(*) as total
                    FROM formacao_inscricao
                    WHERE formacao_id = :formacao_id
                    AND status = 'concluido'
                    AND aproveitamento IS NOT NULL
                    AND deleted_at IS NULL";
        
        $stmtTotal = $this->pdo->prepare($sqlTotal);
        $stmtTotal->execute(['formacao_id' => $formacaoId]);
        $totalGeral = (int)$stmtTotal->fetch()['total'];
        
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
     * Busca acerto por pergunta do quiz para o relatório
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarAcertoPorPergunta(int $formacaoId): array
    {
        // Buscar todas as perguntas do quiz
        $perguntas = $this->buscarPerguntasQuiz($formacaoId);
        
        if (empty($perguntas)) {
            return [];
        }
        
        $acertoPorPergunta = [];
        
        foreach ($perguntas as $pergunta) {
            $perguntaId = (int)$pergunta['id'];
            
            // Contar total de respostas para esta pergunta
            $sqlTotal = "SELECT COUNT(*) as total
                        FROM formacao_respostas fr
                        INNER JOIN formacao_inscricao fi ON fr.inscricao_id = fi.id
                        WHERE fr.pergunta_id = :pergunta_id
                        AND fi.formacao_id = :formacao_id
                        AND fr.deleted_at IS NULL
                        AND fi.deleted_at IS NULL";
            
            $stmtTotal = $this->pdo->prepare($sqlTotal);
            $stmtTotal->execute([
                'pergunta_id' => $perguntaId,
                'formacao_id' => $formacaoId
            ]);
            $totalRespostas = (int)$stmtTotal->fetch()['total'];
            
            // Contar respostas corretas
            $sqlCorretas = "SELECT COUNT(*) as total
                           FROM formacao_respostas fr
                           INNER JOIN formacao_inscricao fi ON fr.inscricao_id = fi.id
                           WHERE fr.pergunta_id = :pergunta_id
                           AND fi.formacao_id = :formacao_id
                           AND fr.correta = 1
                           AND fr.deleted_at IS NULL
                           AND fi.deleted_at IS NULL";
            
            $stmtCorretas = $this->pdo->prepare($sqlCorretas);
            $stmtCorretas->execute([
                'pergunta_id' => $perguntaId,
                'formacao_id' => $formacaoId
            ]);
            $totalCorretas = (int)$stmtCorretas->fetch()['total'];
            
            // Calcular percentual de acerto
            $percentualAcerto = $totalRespostas > 0 ? round(($totalCorretas / $totalRespostas) * 100, 2) : 0;
            
            $acertoPorPergunta[] = [
                'pergunta_id' => $perguntaId,
                'pergunta' => $pergunta['pergunta'],
                'total_respostas' => $totalRespostas,
                'total_corretas' => $totalCorretas,
                'percentual_acerto' => $percentualAcerto,
                'obrigatoria' => true // Assumindo que todas são obrigatórias por padrão
            ];
        }
        
        return $acertoPorPergunta;
    }

    /**
     * Busca desempenho por operador
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarDesempenhoPorOperador(int $formacaoId): array
    {
        $sql = "SELECT 
                    o.id as operador_id,
                    o.nome as operador_nome,
                    COUNT(DISTINCT fi.usuario_id) as participantes_concluintes,
                    AVG(fi.aproveitamento) as aproveitamento_medio
                FROM formacao_inscricao fi
                INNER JOIN aplicacao a ON fi.usuario_id = a.id
                INNER JOIN operadores o ON a.operador_id = o.id
                WHERE fi.formacao_id = :formacao_id 
                    AND fi.status = 'concluido'
                    AND fi.deleted_at IS NULL
                GROUP BY o.id, o.nome
                ORDER BY o.nome ASC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['formacao_id' => $formacaoId]);
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Formatar aproveitamento médio
        foreach ($resultados as &$resultado) {
            $resultado['aproveitamento_medio'] = round((float)($resultado['aproveitamento_medio'] ?? 0), 2);
            $resultado['participantes_concluintes'] = (int)$resultado['participantes_concluintes'];
        }
        unset($resultado);
        
        return $resultados;
    }

    /**
     * Busca progresso de aulas por usuário
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarProgressoAulasPorUsuario(int $formacaoId): array
    {
        // Buscar todas as aulas da formação
        $sqlAulas = "SELECT 
                        fa.id as aula_id,
                        fa.titulo as aula_titulo,
                        fm.id as modulo_id,
                        fm.titulo as modulo_titulo
                     FROM formacao_aula fa
                     INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                     WHERE fm.formacao_id = :formacao_id
                     AND fa.deleted_at IS NULL
                     AND fm.deleted_at IS NULL
                     ORDER BY fm.ordem ASC, fa.ordem ASC";
        
        $stmtAulas = $this->pdo->prepare($sqlAulas);
        $stmtAulas->execute(['formacao_id' => $formacaoId]);
        $aulas = $stmtAulas->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($aulas)) {
            return [];
        }
        
        // Buscar progresso de aulas (se a tabela existir)
        $progressoPorUsuario = [];
        
        // Buscar todas as inscrições
        $sqlInscricoes = "SELECT 
                            fi.id as inscricao_id,
                            fi.usuario_id,
                            u.nome as usuario_nome,
                            o.nome as operador_nome
                         FROM formacao_inscricao fi
                         INNER JOIN aplicacao u ON fi.usuario_id = u.id
                         LEFT JOIN operadores o ON u.operador_id = o.id
                         WHERE fi.formacao_id = :formacao_id
                         AND fi.deleted_at IS NULL";
        
        $stmtInscricoes = $this->pdo->prepare($sqlInscricoes);
        $stmtInscricoes->execute(['formacao_id' => $formacaoId]);
        $inscricoes = $stmtInscricoes->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($inscricoes as $inscricao) {
            $inscricaoId = (int)$inscricao['inscricao_id'];
            $aulasAssistidas = 0;
            $totalAulas = count($aulas);
            
            // Verificar se existe tabela de progresso (tentar buscar)
            try {
                $sqlProgresso = "SELECT COUNT(*) as total
                               FROM formacao_aula_progresso
                               WHERE inscricao_id = :inscricao_id
                               AND assistida = 1";
                
                $stmtProgresso = $this->pdo->prepare($sqlProgresso);
                $stmtProgresso->execute(['inscricao_id' => $inscricaoId]);
                $resultado = $stmtProgresso->fetch();
                $aulasAssistidas = $resultado ? (int)$resultado['total'] : 0;
            } catch (Exception $e) {
                // Tabela não existe ainda, usar 0
                $aulasAssistidas = 0;
            }
            
            $progressoPorUsuario[] = [
                'usuario_id' => (int)$inscricao['usuario_id'],
                'usuario_nome' => $inscricao['usuario_nome'],
                'operador_nome' => $inscricao['operador_nome'] ?? 'N/A',
                'aulas_assistidas' => $aulasAssistidas,
                'total_aulas' => $totalAulas,
                'percentual' => $totalAulas > 0 ? round(($aulasAssistidas / $totalAulas) * 100, 2) : 0
            ];
        }
        
        return $progressoPorUsuario;
    }

    /**
     * Busca módulos completos por usuário
     * 
     * @param int $formacaoId
     * @return array
     */
    public function buscarModulosCompletosPorUsuario(int $formacaoId): array
    {
        // Buscar todos os módulos da formação
        $modulos = $this->buscarModulos($formacaoId);
        
        if (empty($modulos)) {
            return [];
        }
        
        $modulosCompletos = [];
        
        // Buscar todas as inscrições
        $sqlInscricoes = "SELECT 
                            fi.id as inscricao_id,
                            fi.usuario_id,
                            u.nome as usuario_nome,
                            o.nome as operador_nome
                         FROM formacao_inscricao fi
                         INNER JOIN aplicacao u ON fi.usuario_id = u.id
                         LEFT JOIN operadores o ON u.operador_id = o.id
                         WHERE fi.formacao_id = :formacao_id
                         AND fi.deleted_at IS NULL";
        
        $stmtInscricoes = $this->pdo->prepare($sqlInscricoes);
        $stmtInscricoes->execute(['formacao_id' => $formacaoId]);
        $inscricoes = $stmtInscricoes->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($inscricoes as $inscricao) {
            $inscricaoId = (int)$inscricao['inscricao_id'];
            $modulosCompletados = 0;
            
            foreach ($modulos as $modulo) {
                $moduloId = (int)$modulo['id'];
                $aulasModulo = $this->buscarAulas($moduloId);
                $totalAulasModulo = count($aulasModulo);
                
                if ($totalAulasModulo === 0) {
                    continue;
                }
                
                // Verificar se todas as aulas do módulo foram assistidas
                try {
                    $sqlAulasAssistidas = "SELECT COUNT(DISTINCT fap.aula_id) as total
                                          FROM formacao_aula_progresso fap
                                          WHERE fap.inscricao_id = :inscricao_id
                                          AND fap.aula_id IN (
                                              SELECT id FROM formacao_aula 
                                              WHERE modulo_id = :modulo_id 
                                              AND deleted_at IS NULL
                                          )
                                          AND fap.assistida = 1";
                    
                    $stmtAulas = $this->pdo->prepare($sqlAulasAssistidas);
                    $stmtAulas->execute([
                        'inscricao_id' => $inscricaoId,
                        'modulo_id' => $moduloId
                    ]);
                    $aulasAssistidas = (int)$stmtAulas->fetch()['total'];
                    
                    if ($aulasAssistidas >= $totalAulasModulo) {
                        $modulosCompletados++;
                    }
                } catch (Exception $e) {
                    // Tabela não existe, considerar como não completo
                }
            }
            
            $modulosCompletos[] = [
                'usuario_id' => (int)$inscricao['usuario_id'],
                'usuario_nome' => $inscricao['usuario_nome'],
                'operador_nome' => $inscricao['operador_nome'] ?? 'N/A',
                'modulos_completados' => $modulosCompletados,
                'total_modulos' => count($modulos),
                'percentual' => count($modulos) > 0 ? round(($modulosCompletados / count($modulos)) * 100, 2) : 0
            ];
        }
        
        return $modulosCompletos;
    }

    /**
     * Registra progresso de uma aula (marca como assistida)
     * 
     * @param int $inscricaoId
     * @param int $aulaId
     * @param int $tempoAssistido Tempo em segundos (opcional)
     * @return array ['success' => bool, 'message' => string, 'progresso_atualizado' => bool]
     */
    public function marcarAulaConcluida($inscricaoId, $aulaId, $tempoAssistido = 0)
    {
        try {
            $inscricaoId = (int)$inscricaoId;
            $aulaId = (int)$aulaId;
            $tempoAssistido = (int)$tempoAssistido;
            
            // Verificar se a inscrição existe
            $sqlInscricao = "SELECT id, formacao_id FROM formacao_inscricao 
                            WHERE id = :inscricao_id AND deleted_at IS NULL LIMIT 1";
            $stmtInscricao = $this->pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['inscricao_id' => $inscricaoId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            
            if (!$inscricao) {
                return [
                    'success' => false,
                    'message' => 'Inscrição não encontrada',
                    'progresso_atualizado' => false
                ];
            }
            
            // Verificar se a aula existe e pertence à formação
            $formacaoId = (int)$inscricao['formacao_id'];
            $sqlAula = "SELECT fa.id 
                       FROM formacao_aula fa
                       INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                       WHERE fa.id = :aula_id 
                       AND fm.formacao_id = :formacao_id 
                       AND fa.deleted_at IS NULL 
                       AND fm.deleted_at IS NULL
                       LIMIT 1";
            $stmtAula = $this->pdo->prepare($sqlAula);
            $stmtAula->execute(['aula_id' => $aulaId, 'formacao_id' => $formacaoId]);
            $aula = $stmtAula->fetch(PDO::FETCH_ASSOC);
            
            if (!$aula) {
                return [
                    'success' => false,
                    'message' => 'Aula não encontrada ou não pertence à formação',
                    'progresso_atualizado' => false
                ];
            }
            
            // Verificar se já existe registro de progresso
            $sqlExiste = "SELECT id, assistida FROM formacao_aula_progresso 
                         WHERE inscricao_id = :inscricao_id AND aula_id = :aula_id LIMIT 1";
            $stmtExiste = $this->pdo->prepare($sqlExiste);
            $stmtExiste->execute(['inscricao_id' => $inscricaoId, 'aula_id' => $aulaId]);
            $progressoExistente = $stmtExiste->fetch(PDO::FETCH_ASSOC);
            
            $this->pdo->beginTransaction();
            
            try {
                if ($progressoExistente) {
                    // Atualizar registro existente
                    $sqlUpdate = "UPDATE formacao_aula_progresso 
                                 SET assistida = 1, 
                                     tempo_assistido = :tempo_assistido,
                                     updated_at = CURRENT_TIMESTAMP
                                 WHERE id = :id";
                    $stmtUpdate = $this->pdo->prepare($sqlUpdate);
                    $stmtUpdate->execute([
                        'tempo_assistido' => $tempoAssistido,
                        'id' => (int)$progressoExistente['id']
                    ]);
                    $jaEraAssistida = (int)$progressoExistente['assistida'] === 1;
                } else {
                    // Criar novo registro
                    $sqlInsert = "INSERT INTO formacao_aula_progresso 
                                 (inscricao_id, aula_id, assistida, tempo_assistido) 
                                 VALUES (:inscricao_id, :aula_id, 1, :tempo_assistido)";
                    $stmtInsert = $this->pdo->prepare($sqlInsert);
                    $stmtInsert->execute([
                        'inscricao_id' => $inscricaoId,
                        'aula_id' => $aulaId,
                        'tempo_assistido' => $tempoAssistido
                    ]);
                    $jaEraAssistida = false;
                }
                
                // Se não era assistida antes, atualizar progresso na inscrição
                $progressoAtualizado = false;
                if (!$jaEraAssistida) {
                    // Contar total de aulas assistidas
                    $sqlCount = "SELECT COUNT(*) as total
                                FROM formacao_aula_progresso
                                WHERE inscricao_id = :inscricao_id AND assistida = 1";
                    $stmtCount = $this->pdo->prepare($sqlCount);
                    $stmtCount->execute(['inscricao_id' => $inscricaoId]);
                    $resultado = $stmtCount->fetch(PDO::FETCH_ASSOC);
                    $progressoAtual = (int)$resultado['total'];
                    
                    // Atualizar progresso_atual na inscrição
                    $sqlUpdateInscricao = "UPDATE formacao_inscricao 
                                          SET progresso_atual = :progresso_atual,
                                              updated_at = CURRENT_TIMESTAMP
                                          WHERE id = :inscricao_id";
                    $stmtUpdateInscricao = $this->pdo->prepare($sqlUpdateInscricao);
                    $stmtUpdateInscricao->execute([
                        'progresso_atual' => $progressoAtual,
                        'inscricao_id' => $inscricaoId
                    ]);
                    $progressoAtualizado = true;
                }
                
                $this->pdo->commit();
                
                return [
                    'success' => true,
                    'message' => 'Aula marcada como concluída com sucesso',
                    'progresso_atualizado' => $progressoAtualizado
                ];
                
            } catch (Exception $e) {
                $this->pdo->rollBack();
                throw $e;
            }
            
        } catch (PDOException $e) {
            error_log('Erro ao marcar aula como concluída: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erro ao marcar aula como concluída',
                'progresso_atualizado' => false
            ];
        } catch (Exception $e) {
            error_log('Erro ao marcar aula como concluída: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erro ao marcar aula como concluída: ' . $e->getMessage(),
                'progresso_atualizado' => false
            ];
        }
    }

    /**
     * Busca progresso de aulas por inscrição
     * 
     * @param int $inscricaoId
     * @return array Array com aula_id => assistida
     */
    public function buscarProgressoPorInscricao($inscricaoId)
    {
        try {
            $inscricaoId = (int)$inscricaoId;
            
            $sql = "SELECT aula_id, assistida 
                   FROM formacao_aula_progresso 
                   WHERE inscricao_id = :inscricao_id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['inscricao_id' => $inscricaoId]);
            $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $progresso = array();
            foreach ($resultados as $row) {
                $progresso[(int)$row['aula_id']] = (int)$row['assistida'] === 1;
            }
            
            return $progresso;
            
        } catch (Exception $e) {
            error_log('Erro ao buscar progresso por inscrição: ' . $e->getMessage());
            return array();
        }
    }

    /**
     * Verifica se uma formação está totalmente concluída para um usuário
     * 
     * @param int $inscricaoId
     * @return bool
     */
    public function verificarFormacaoConcluida($inscricaoId)
    {
        try {
            $inscricaoId = (int)$inscricaoId;
            
            // Buscar dados da inscrição
            $sqlInscricao = "SELECT formacao_id, progresso_atual, progresso_total, status
                           FROM formacao_inscricao 
                           WHERE id = :inscricao_id AND deleted_at IS NULL";
            $stmtInscricao = $this->pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['inscricao_id' => $inscricaoId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            
            if (!$inscricao) {
                return false;
            }
            
            $progressoAtual = (int)$inscricao['progresso_atual'];
            $progressoTotal = (int)$inscricao['progresso_total'];
            
            // Se progresso_total for 0, calcular dinamicamente
            if ($progressoTotal === 0) {
                $formacaoId = (int)$inscricao['formacao_id'];
                $sqlTotalAulas = "SELECT COUNT(*) as total
                                FROM formacao_aula fa
                                INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                                WHERE fm.formacao_id = :formacao_id 
                                AND fa.deleted_at IS NULL 
                                AND fm.deleted_at IS NULL";
                $stmtTotalAulas = $this->pdo->prepare($sqlTotalAulas);
                $stmtTotalAulas->execute(['formacao_id' => $formacaoId]);
                $resultadoTotalAulas = $stmtTotalAulas->fetch();
                $progressoTotal = (int)($resultadoTotalAulas['total'] ?? 0);
            }
            
            // Verificar se todas as aulas foram assistidas
            if ($progressoTotal > 0 && $progressoAtual >= $progressoTotal) {
                // Verificar se realmente todas as aulas estão marcadas como assistidas
                $sqlAulasAssistidas = "SELECT COUNT(*) as total
                                      FROM formacao_aula_progresso
                                      WHERE inscricao_id = :inscricao_id AND assistida = 1";
                $stmtAulasAssistidas = $this->pdo->prepare($sqlAulasAssistidas);
                $stmtAulasAssistidas->execute(['inscricao_id' => $inscricaoId]);
                $resultado = $stmtAulasAssistidas->fetch();
                $aulasAssistidas = (int)$resultado['total'];
                
                return $aulasAssistidas >= $progressoTotal;
            }
            
            return false;
            
        } catch (Exception $e) {
            error_log('Erro ao verificar se formação está concluída: ' . $e->getMessage());
            return false;
        }
    }
}

