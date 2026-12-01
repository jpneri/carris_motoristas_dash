<?php
/**
 * Model para Clientes (Utilizadores da Aplicação)
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Cliente
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca um cliente por email
     * 
     * @param string $email
     * @return array|false Retorna array com dados do cliente ou false se não encontrar
     */
    public function buscarPorEmail(string $email): array|false
    {
        $sql = "SELECT 
                    c.id,
                    c.nome,
                    c.apelido,
                    c.email,
                    c.senha_hash,
                    c.status,
                    c.operador_id,
                    c.permissao_id,
                    o.nome AS operador_nome,
                    o.codigo AS operador_codigo,
                    p.nome AS permissao_nome,
                    p.slug AS permissao_slug,
                    COALESCE(c.diamante, 0) AS diamante_inicial,
                    COALESCE(c.estrela, 0) AS estrela_inicial,
                    COALESCE(c.pontuacao, 0) AS pontuacao,
                    COALESCE(c.nivel, 1) AS nivel,
                    c.device_uuid,
                    c.push_token,
                    c.device_type,
                    c.device_os_version,
                    c.device_updated_at
                FROM aplicacao c
                INNER JOIN operadores o ON c.operador_id = o.id
                INNER JOIN permissoes p ON c.permissao_id = p.id
                WHERE c.email = :email 
                    AND c.excluido_em IS NULL";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['email' => $email]);
        
        $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($cliente === false) {
            return false;
        }

        // Calcular saldo atual baseado em transações (tempo real)
        $saldoInicialDiamante = (int)$cliente['diamante_inicial'];
        $saldoInicialEstrela = (int)$cliente['estrela_inicial'];
        
        // Buscar saldo atual calculado pelas transações
        require_once __DIR__ . '/Transacao.php';
        $transacaoModel = new Transacao();
        $saldoAtual = $transacaoModel->calcularSaldoAtual($cliente['id'], $saldoInicialDiamante, $saldoInicialEstrela);
        
        // Usar saldo calculado das transações e mapear "estrela" para "ouro"
        $cliente['diamante'] = $saldoAtual['diamante'];
        $cliente['ouro'] = $saldoAtual['estrela']; // Mapear estrela para ouro na resposta
        
        unset($cliente['diamante_inicial'], $cliente['estrela_inicial']);
        
        return $cliente;
    }

    /**
     * Verifica se a senha está correta
     * 
     * @param string $senha Senha em texto plano
     * @param string $hash Hash da senha armazenado no banco
     * @return bool
     */
    public function verificarSenha(string $senha, string $hash): bool
    {
        return password_verify($senha, $hash);
    }

    /**
     * Verifica se o cliente está ativo
     * 
     * @param string $status
     * @return bool
     */
    public function estaAtivo(string $status): bool
    {
        return $status === 'ativo';
    }

    /**
     * Lista todos os clientes com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais (nome, status, operador, permissao)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        try {
            $offset = ($pagina - 1) * $porPagina;
            $where = ['c.excluido_em IS NULL'];
            $params = [];

            // Aplicar filtros
            if (!empty($filtros['nome'])) {
                $where[] = '(c.nome LIKE :nome OR c.apelido LIKE :nome OR c.email LIKE :nome)';
                $params['nome'] = '%' . $filtros['nome'] . '%';
            }

            if (!empty($filtros['status'])) {
                $where[] = 'c.status = :status';
                $params['status'] = $filtros['status'];
            }

            if (!empty($filtros['operador'])) {
                // Se for string com vírgulas, tratar como múltiplos códigos
                if (strpos($filtros['operador'], ',') !== false) {
                    $codigos = array_map('trim', explode(',', $filtros['operador']));
                    $codigos = array_filter($codigos, function($c) { return !empty($c); });
                    if (!empty($codigos)) {
                        $placeholders = [];
                        foreach ($codigos as $i => $codigo) {
                            $key = 'operador_' . $i;
                            $placeholders[] = ':' . $key;
                            $params[$key] = $codigo;
                        }
                        $where[] = 'o.codigo IN (' . implode(',', $placeholders) . ')';
                    }
                } else {
                    $where[] = 'o.codigo = :operador';
                    $params['operador'] = $filtros['operador'];
                }
            }
            
            // Filtro por IDs de operadores (considera operador_id E campo JSON operadores)
            if (!empty($filtros['operadores_ids']) && is_array($filtros['operadores_ids'])) {
                $operadoresIds = array_map('intval', array_filter($filtros['operadores_ids'], 'is_numeric'));
                if (!empty($operadoresIds)) {
                    $placeholders = [];
                    $jsonConditions = [];
                    foreach ($operadoresIds as $i => $id) {
                        $key = 'operador_id_' . $i;
                        $placeholders[] = ':' . $key;
                        $params[$key] = $id;
                        // Verificar se o ID está no JSON operadores usando JSON_SEARCH
                        $jsonKey = 'operador_json_' . $i;
                        $jsonConditions[] = '(c.operadores IS NOT NULL AND JSON_SEARCH(c.operadores, "one", :' . $jsonKey . ') IS NOT NULL)';
                        $params[$jsonKey] = $id;
                    }
                    // Filtrar por operador_id OU por IDs no campo JSON operadores
                    $where[] = '(c.operador_id IN (' . implode(',', $placeholders) . ') OR ' . implode(' OR ', $jsonConditions) . ')';
                }
            }

            if (!empty($filtros['permissao'])) {
                $where[] = 'p.slug = :permissao';
                $params['permissao'] = $filtros['permissao'];
            }
            
            // Filtro por múltiplas permissões (array)
            if (!empty($filtros['permissoes']) && is_array($filtros['permissoes'])) {
                $placeholders = [];
                foreach ($filtros['permissoes'] as $index => $permissao) {
                    $key = 'permissao_' . $index;
                    $placeholders[] = ':' . $key;
                    $params[$key] = $permissao;
                }
                if (!empty($placeholders)) {
                    $where[] = 'p.slug IN (' . implode(',', $placeholders) . ')';
                }
            }

            $whereClause = implode(' AND ', $where);

            // Query para contar total
            $sqlCount = "SELECT COUNT(*) as total 
                         FROM aplicacao c
                         INNER JOIN operadores o ON c.operador_id = o.id
                         INNER JOIN permissoes p ON c.permissao_id = p.id
                         WHERE $whereClause";
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute($params);
            $result = $stmtCount->fetch(PDO::FETCH_ASSOC);
            $total = $result ? (int)$result['total'] : 0;

            // Query para buscar dados
            $sql = "SELECT 
                    c.id,
                    c.nome,
                    c.apelido,
                    CONCAT(c.nome, ' ', c.apelido) AS nome_completo,
                    c.email,
                    c.status,
                    c.operador_id,
                    c.operadores,
                    o.nome AS operador_nome,
                    o.codigo AS operador_codigo,
                    c.permissao_id,
                    p.nome AS permissao_nome,
                    p.slug AS permissao_slug,
                    COALESCE(c.diamante, 0) AS diamante_inicial,
                    COALESCE(c.estrela, 0) AS estrela_inicial,
                    COALESCE(c.pontuacao, 0) AS pontuacao,
                    COALESCE(c.nivel, 1) AS nivel,
                    c.device_uuid,
                    c.device_type,
                    c.device_os_version,
                    c.criado_em,
                    c.atualizado_em
                FROM aplicacao c
                INNER JOIN operadores o ON c.operador_id = o.id
                INNER JOIN permissoes p ON c.permissao_id = p.id
                WHERE $whereClause
                ORDER BY c.nome ASC, c.apelido ASC, c.id ASC
                LIMIT :limit OFFSET :offset";

            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Calcular saldo atual baseado em transações (tempo real) para cada cliente
            require_once __DIR__ . '/Transacao.php';
            $transacaoModel = new Transacao();
            
            foreach ($dados as &$cliente) {
                // Processar operadores (se for JSON, converter para array de IDs e buscar nomes)
                $operadoresRaw = $cliente['operadores'] ?? null;
                $operadoresNomesArray = [];
                
                if (!empty($operadoresRaw) && $operadoresRaw !== null && trim($operadoresRaw) !== '' && trim($operadoresRaw) !== 'null') {
                    // Converter para string se necessário
                    if (!is_string($operadoresRaw)) {
                        $operadoresRaw = (string)$operadoresRaw;
                    }
                    
                    // Tentar fazer decode do JSON
                    $operadorJson = json_decode($operadoresRaw, true);
                    
                    if (json_last_error() === JSON_ERROR_NONE && is_array($operadorJson)) {
                        // É JSON válido - processar array
                        $operadoresIds = array_map('intval', array_filter($operadorJson, 'is_numeric'));
                        
                        // Buscar nomes dos operadores
                        if (!empty($operadoresIds)) {
                            $ids = implode(',', $operadoresIds);
                            $sqlOps = "SELECT id, nome FROM operadores WHERE id IN ($ids) AND ativo = 1";
                            $stmtOps = $this->pdo->query($sqlOps);
                            $operadoresNomes = $stmtOps->fetchAll(PDO::FETCH_ASSOC);
                            $operadoresNomesArray = array_column($operadoresNomes, 'nome');
                        }
                    }
                }
                
                // Se não houver operadores em JSON, usar operador_nome como fallback
                if (empty($operadoresNomesArray)) {
                    $operadoresNomesArray = [$cliente['operador_nome']];
                }
                
                // Atualizar operador_nome com todos os nomes separados por vírgula
                $cliente['operador_nome'] = implode(', ', $operadoresNomesArray);
                $saldoInicialDiamante = (int)$cliente['diamante_inicial'];
                $saldoInicialEstrela = (int)$cliente['estrela_inicial'];
                
                // Buscar saldo atual calculado pelas transações
                $saldoAtual = $transacaoModel->calcularSaldoAtual($cliente['id'], $saldoInicialDiamante, $saldoInicialEstrela);
                
                // Usar saldo calculado das transações e mapear "estrela" para "ouro"
                $cliente['diamante'] = $saldoAtual['diamante'];
                $cliente['ouro'] = $saldoAtual['estrela']; // Mapear estrela para ouro na resposta
                
                unset($cliente['diamante_inicial'], $cliente['estrela_inicial']);
            }

            $totalPaginas = $porPagina > 0 ? ceil($total / $porPagina) : 0;

            return [
                'dados' => $dados,
                'total' => $total,
                'pagina' => $pagina,
                'total_paginas' => $totalPaginas,
                'por_pagina' => $porPagina
            ];
        } catch (PDOException $e) {
            error_log('Erro SQL em Cliente::listar(): ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Busca um cliente por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        $sql = "SELECT 
                    c.id,
                    c.nome,
                    c.apelido,
                    CONCAT(c.nome, ' ', c.apelido) AS nome_completo,
                    c.email,
                    c.status,
                    c.operador_id,
                    c.operadores,
                    o.nome AS operador_nome,
                    o.codigo AS operador_codigo,
                    c.permissao_id,
                    p.nome AS permissao_nome,
                    p.slug AS permissao_slug,
                    COALESCE(c.diamante, 0) AS diamante_inicial,
                    COALESCE(c.estrela, 0) AS estrela_inicial,
                    COALESCE(c.pontuacao, 0) AS pontuacao,
                    COALESCE(c.nivel, 1) AS nivel,
                    c.device_uuid,
                    c.push_token,
                    c.device_type,
                    c.device_os_version,
                    c.device_updated_at,
                    c.criado_em,
                    c.atualizado_em
                FROM aplicacao c
                INNER JOIN operadores o ON c.operador_id = o.id
                INNER JOIN permissoes p ON c.permissao_id = p.id
                WHERE c.id = :id AND c.excluido_em IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $cliente = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($cliente === false) {
            return false;
        }

        // Processar operadores (se for JSON, converter para array de IDs)
        $operadoresRaw = $cliente['operadores'] ?? null;
        $cliente['operadores_ids'] = [];
        
        if (!empty($operadoresRaw)) {
            // Tentar fazer decode do JSON
            $operadorJson = json_decode($operadoresRaw, true);
            
            if (json_last_error() === JSON_ERROR_NONE && is_array($operadorJson)) {
                // É JSON válido - processar array
                $operadoresIds = array_map('intval', array_filter($operadorJson, 'is_numeric'));
                $cliente['operadores_ids'] = $operadoresIds;
            }
        }
        // Se não houver operadores em JSON, usar operador_id como fallback
        if (empty($cliente['operadores_ids']) && !empty($cliente['operador_id'])) {
            $cliente['operadores_ids'] = [(int)$cliente['operador_id']];
        }

        // Calcular saldo atual baseado em transações (tempo real)
        $saldoInicialDiamante = (int)$cliente['diamante_inicial'];
        $saldoInicialEstrela = (int)$cliente['estrela_inicial'];
        
        // Buscar saldo atual calculado pelas transações
        require_once __DIR__ . '/Transacao.php';
        $transacaoModel = new Transacao();
        $saldoAtual = $transacaoModel->calcularSaldoAtual($id, $saldoInicialDiamante, $saldoInicialEstrela);
        
        // Usar saldo calculado das transações e mapear "estrela" para "ouro"
        $cliente['diamante'] = $saldoAtual['diamante'];
        $cliente['ouro'] = $saldoAtual['estrela']; // Mapear estrela para ouro na resposta
        
        unset($cliente['diamante_inicial'], $cliente['estrela_inicial']);

        return $cliente;
    }

    /**
     * Cria um novo cliente
     * 
     * @param array $dados
     * @return int ID do cliente criado
     */
    public function criar(array $dados): int
    {
        // Hash da senha
        $senhaHash = password_hash($dados['senha'], PASSWORD_DEFAULT);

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

        // Construir SQL - adicionar campo operadores se existir na tabela
        $sql = "INSERT INTO aplicacao (nome, apelido, email, senha_hash, operador_id, permissao_id, status, diamante, estrela, pontuacao, nivel";
        $values = "VALUES (:nome, :apelido, :email, :senha_hash, :operador_id, :permissao_id, :status, :diamante, :estrela, :pontuacao, :nivel";
        $params = [
                'nome' => trim($dados['nome']),
                'apelido' => trim($dados['apelido']),
                'email' => trim($dados['email']),
                'senha_hash' => $senhaHash,
                'operador_id' => (int)$dados['operador_id'],
                'permissao_id' => (int)$dados['permissao_id'],
                'status' => $dados['status'] ?? 'ativo',
                'diamante' => isset($dados['diamante']) ? (int)$dados['diamante'] : 0,
                'estrela' => isset($dados['estrela']) ? (int)$dados['estrela'] : 0,
                'pontuacao' => isset($dados['pontuacao']) ? (int)$dados['pontuacao'] : 0,
                'nivel' => isset($dados['nivel']) ? (int)$dados['nivel'] : 1
        ];
        
        // Adicionar campo operadores se houver JSON
        try {
            // Verificar se o campo operadores existe na tabela
            $stmtCheck = $this->pdo->query("SHOW COLUMNS FROM aplicacao LIKE 'operadores'");
            $fieldExists = $stmtCheck->rowCount() > 0;
            
            if ($fieldExists && $operadorJson !== null) {
                $sql .= ", operadores) ";
                $values .= ", :operadores)";
                $params['operadores'] = $operadorJson;
            } else {
                $sql .= ") ";
                $values .= ")";
            }
            
            $sql .= $values;
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar cliente: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            error_log('Dados: ' . print_r($params, true));
            throw $e;
        }
    }

    /**
     * Atualiza um cliente existente
     * 
     * @param int $id
     * @param array $dados
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
    {
        // Preparar dados para atualização
        $campos = [
            'nome' => trim($dados['nome']),
            'apelido' => trim($dados['apelido']),
            'email' => trim($dados['email']),
            'operador_id' => (int)$dados['operador_id'],
            'permissao_id' => (int)$dados['permissao_id'],
            'status' => $dados['status'] ?? 'ativo'
        ];

        // Converter array de IDs de operadores para JSON (se fornecido)
        $operadorJson = null;
        if (isset($dados['operadores']) && is_array($dados['operadores']) && !empty($dados['operadores'])) {
            $operadoresIds = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadorJson = json_encode($operadoresIds);
            }
        } elseif (isset($dados['operador']) && $dados['operador'] !== '' && $dados['operador'] !== null) {
            // Se vier como string separada por vírgula (IDs)
            $operadores = array_map('trim', explode(',', $dados['operador']));
            $operadoresIds = array_map('intval', array_filter($operadores, 'is_numeric'));
            if (!empty($operadoresIds)) {
                $operadorJson = json_encode($operadoresIds);
            } else {
                $operadorJson = null;
            }
        }
        // Se operador/operadores não foi enviado, não atualizar (manter valor existente)

        // Adicionar campos de gamificação se fornecidos
        if (isset($dados['diamante'])) {
            $campos['diamante'] = (int)$dados['diamante'];
        }
        if (isset($dados['estrela'])) {
            $campos['estrela'] = (int)$dados['estrela'];
        }
        // Compatibilidade com nomes antigos (deprecated)
        if (isset($dados['moedas_amarelas'])) {
            $campos['diamante'] = (int)$dados['moedas_amarelas'];
        }
        if (isset($dados['moedas_prata'])) {
            $campos['estrela'] = (int)$dados['moedas_prata'];
        }
        if (isset($dados['pontuacao'])) {
            $campos['pontuacao'] = (int)$dados['pontuacao'];
        }
        if (isset($dados['nivel'])) {
            $campos['nivel'] = (int)$dados['nivel'];
        }

        // Atualizar senha se fornecida
        if (!empty($dados['senha'])) {
            $campos['senha_hash'] = password_hash($dados['senha'], PASSWORD_DEFAULT);
        }

        // Construir SQL dinamicamente
        $setParts = [];
        foreach ($campos as $key => $value) {
            $setParts[] = "$key = :$key";
        }
        
        // Adicionar campo operadores se o campo existe na tabela e há JSON para salvar
        try {
            $stmtCheck = $this->pdo->query("SHOW COLUMNS FROM aplicacao LIKE 'operadores'");
            $fieldExists = $stmtCheck->rowCount() > 0;
            
            if ($fieldExists && $operadorJson !== null) {
                $setParts[] = "operadores = :operadores";
                $campos['operadores'] = $operadorJson;
            }
        } catch (PDOException $e) {
            // Ignorar erro se não conseguir verificar campo
            error_log('Aviso: Não foi possível verificar campo operadores: ' . $e->getMessage());
        }
        
        $setClause = implode(', ', $setParts);
        $sql = "UPDATE aplicacao SET $setClause WHERE id = :id AND excluido_em IS NULL";
        $campos['id'] = $id;

        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($campos);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar cliente: ' . $e->getMessage());
            error_log('SQL: ' . $sql);
            return false;
        }
    }

    /**
     * Exclui um cliente (hard delete)
     * 
     * @param int $id
     * @return bool
     */
    public function excluir(int $id): bool
    {
        try {
            // DELETE físico - remove o registro do banco
            $sql = "DELETE FROM aplicacao WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            
            // Verificar se alguma linha foi afetada
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Erro SQL ao excluir cliente: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona ou remove pontos do usuário
     * 
     * @param int $id ID do cliente
     * @param int $pontos Quantidade de pontos (pode ser negativo para remover)
     * @return bool
     */
    public function adicionarPontos(int $id, int $pontos): bool
    {
        try {
            $sql = "UPDATE aplicacao 
                    SET pontuacao = GREATEST(0, COALESCE(pontuacao, 0) + :pontos)
                    WHERE id = :id AND excluido_em IS NULL";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $id,
                'pontos' => $pontos
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao adicionar pontos: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona ou remove moedas diamante do usuário
     * 
     * @param int $id ID do cliente
     * @param int $moedas Quantidade de moedas (pode ser negativo para remover)
     * @return bool
     */
    public function adicionarDiamante(int $id, int $moedas): bool
    {
        try {
            $sql = "UPDATE aplicacao 
                    SET diamante = GREATEST(0, COALESCE(diamante, 0) + :moedas)
                    WHERE id = :id AND excluido_em IS NULL";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $id,
                'moedas' => $moedas
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao adicionar diamante: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona ou remove moedas estrela do usuário
     * 
     * @param int $id ID do cliente
     * @param int $moedas Quantidade de moedas (pode ser negativo para remover)
     * @return bool
     */
    public function adicionarEstrela(int $id, int $moedas): bool
    {
        try {
            $sql = "UPDATE aplicacao 
                    SET estrela = GREATEST(0, COALESCE(estrela, 0) + :moedas)
                    WHERE id = :id AND excluido_em IS NULL";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $id,
                'moedas' => $moedas
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao adicionar estrela: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza o nível do usuário
     * 
     * @param int $id ID do cliente
     * @param int $nivel Novo nível
     * @return bool
     */
    public function atualizarNivel(int $id, int $nivel): bool
    {
        try {
            $sql = "UPDATE aplicacao 
                    SET nivel = :nivel
                    WHERE id = :id AND excluido_em IS NULL";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $id,
                'nivel' => max(1, (int)$nivel) // Garantir que o nível seja pelo menos 1
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar nível: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza gamificação do usuário (pontos, moedas e nível)
     * Agora cria transações automaticamente quando moedas são adicionadas/removidas
     * 
     * @param int $id ID do cliente
     * @param array $dados Array com pontuacao, diamante, estrela, nivel (opcionais)
     * @param array $dadosTransacao Dados opcionais para criar transação (categoria, titulo, descricao, referencia)
     * @return bool
     */
    public function atualizarGamificacao(int $id, array $dados, array $dadosTransacao = []): bool
    {
        try {
            $this->pdo->beginTransaction();
            
            $setParts = [];
            $params = ['id' => $id];
            $transacoes = [];

            if (isset($dados['pontuacao'])) {
                $setParts[] = "pontuacao = GREATEST(0, COALESCE(pontuacao, 0) + :pontuacao)";
                $params['pontuacao'] = (int)$dados['pontuacao'];
            }

            if (isset($dados['diamante'])) {
                $valor = (int)$dados['diamante'];
                
                // Criar transação se houver valor (NÃO atualizar tabela aplicacao)
                if ($valor != 0) {
                    $transacoes[] = [
                        'tipo' => $valor > 0 ? 'ganho' : 'gasto',
                        'moeda' => 'diamante',
                        'valor' => abs($valor),
                        'categoria' => $dadosTransacao['categoria'] ?? 'Sistema',
                        'titulo' => $dadosTransacao['titulo'] ?? ($valor > 0 ? 'Ganho de Diamantes' : 'Gasto de Diamantes'),
                        'descricao' => $dadosTransacao['descricao'] ?? null,
                        'referencia' => $dadosTransacao['referencia'] ?? null
                    ];
                }
            }

            if (isset($dados['estrela'])) {
                $valor = (int)$dados['estrela'];
                
                // Criar transação se houver valor (NÃO atualizar tabela aplicacao)
                if ($valor != 0) {
                    $transacoes[] = [
                        'tipo' => $valor > 0 ? 'ganho' : 'gasto',
                        'moeda' => 'estrela',
                        'valor' => abs($valor),
                        'categoria' => $dadosTransacao['categoria'] ?? 'Sistema',
                        'titulo' => $dadosTransacao['titulo'] ?? ($valor > 0 ? 'Ganho de Estrelas' : 'Gasto de Estrelas'),
                        'descricao' => $dadosTransacao['descricao'] ?? null,
                        'referencia' => $dadosTransacao['referencia'] ?? null
                    ];
                }
            }

            if (isset($dados['nivel'])) {
                $setParts[] = "nivel = :nivel";
                $params['nivel'] = max(1, (int)$dados['nivel']);
            }

            // Atualizar tabela aplicacao apenas se houver campos para atualizar (pontuacao, nivel)
            if (!empty($setParts)) {
                $setClause = implode(', ', $setParts);
                $sql = "UPDATE aplicacao SET $setClause WHERE id = :id AND excluido_em IS NULL";

                $stmt = $this->pdo->prepare($sql);
                $resultado = $stmt->execute($params);

                if (!$resultado) {
                    $this->pdo->rollBack();
                    return false;
                }
            }

            // Criar transações se houver (diamante e estrela são apenas registradas em transacoes)
            if (!empty($transacoes)) {
                require_once __DIR__ . '/Transacao.php';
                $transacaoModel = new Transacao();
                
                foreach ($transacoes as $trans) {
                    $trans['status'] = 'confirmado';
                    $transacaoModel->criar($id, $trans);
                }
            }

            // Se não houver campos para atualizar E não houver transações, retornar false
            if (empty($setParts) && empty($transacoes)) {
                $this->pdo->rollBack();
                return false;
            }

            $this->pdo->commit();
            return true;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            error_log('Erro SQL ao atualizar gamificação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza informações do dispositivo do usuário
     * Como cada usuário tem apenas um dispositivo, sempre atualiza o registro existente
     * 
     * @param int $id ID do cliente
     * @param array $dados Array com device_uuid, push_token, device_type, device_os_version
     * @return bool
     */
    public function atualizarDispositivo(int $id, array $dados): bool
    {
        try {
            $campos = [];
            $params = ['id' => $id];

            if (isset($dados['device_uuid'])) {
                $campos[] = "device_uuid = :device_uuid";
                $params['device_uuid'] = trim($dados['device_uuid']);
            }

            if (isset($dados['push_token'])) {
                $campos[] = "push_token = :push_token";
                $params['push_token'] = trim($dados['push_token']);
            }

            if (isset($dados['device_type'])) {
                $tipo = strtolower(trim($dados['device_type']));
                if (in_array($tipo, ['android', 'ios'])) {
                    $campos[] = "device_type = :device_type";
                    $params['device_type'] = $tipo;
                }
            }

            if (isset($dados['device_os_version'])) {
                $campos[] = "device_os_version = :device_os_version";
                $params['device_os_version'] = trim($dados['device_os_version']);
            }

            if (empty($campos)) {
                return false; // Nenhum campo para atualizar
            }

            // Adicionar timestamp de atualização
            $campos[] = "device_updated_at = NOW()";

            $setClause = implode(', ', $campos);
            $sql = "UPDATE aplicacao SET $setClause WHERE id = :id AND excluido_em IS NULL";

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar dispositivo: ' . $e->getMessage());
            return false;
        }
    }
}

