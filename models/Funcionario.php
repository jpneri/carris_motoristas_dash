<?php
/**
 * Model para Funcionários (Utilizadores da Administração)
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Funcionario
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca um funcionário por email
     * 
     * @param string $email
     * @return array|false Retorna array com dados do funcionário ou false se não encontrar
     */
    public function buscarPorEmail(string $email): array|false
    {
        $sql = "SELECT 
                    f.id,
                    f.nome,
                    f.apelido,
                    f.email,
                    f.senha_hash,
                    f.status,
                    f.permissao_id,
                    f.permitir_acesso,
                    p.nome AS permissao_nome,
                    p.slug AS permissao_slug,
                    GROUP_CONCAT(o.id) AS operadores_ids,
                    GROUP_CONCAT(o.nome ORDER BY o.nome SEPARATOR ', ') AS operadores_nomes,
                    GROUP_CONCAT(o.codigo ORDER BY o.codigo SEPARATOR ', ') AS operadores_codigos
                FROM administracao f
                INNER JOIN permissoes p ON f.permissao_id = p.id
                LEFT JOIN administracao_operadores fo ON f.id = fo.administracao_id
                LEFT JOIN operadores o ON fo.operador_id = o.id
                WHERE f.email = :email 
                    AND f.excluido_em IS NULL
                GROUP BY f.id, f.nome, f.apelido, f.email, f.senha_hash, f.status, f.permissao_id, f.permitir_acesso, p.nome, p.slug";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['email' => $email]);
        
        $funcionario = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($funcionario === false) {
            return false;
        }
        
        if ($funcionario && isset($funcionario['operadores_ids']) && $funcionario['operadores_ids']) {
            $funcionario['operadores_ids'] = explode(',', $funcionario['operadores_ids']);
        } else {
            $funcionario['operadores_ids'] = [];
            $funcionario['operadores_nomes'] = 'Todas';
        }
        
        return $funcionario;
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
     * Verifica se o funcionário está ativo
     * 
     * @param string $status
     * @return bool
     */
    public function estaAtivo(string $status): bool
    {
        return $status === 'ativo';
    }

    /**
     * Lista todos os funcionários com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais (nome, status, operador, permissao)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $offset = ($pagina - 1) * $porPagina;
        $where = ['f.excluido_em IS NULL'];
        $params = [];

        // Aplicar filtros
        if (!empty($filtros['nome'])) {
            $nomeFiltro = '%' . $filtros['nome'] . '%';
            $where[] = '(f.nome LIKE :nome_filtro1 OR f.apelido LIKE :nome_filtro2 OR f.email LIKE :nome_filtro3)';
            $params['nome_filtro1'] = $nomeFiltro;
            $params['nome_filtro2'] = $nomeFiltro;
            $params['nome_filtro3'] = $nomeFiltro;
        }

        if (!empty($filtros['status'])) {
            $where[] = 'f.status = :status';
            $params['status'] = $filtros['status'];
        }

        if (!empty($filtros['operador'])) {
            $where[] = 'o.codigo = :operador';
            $params['operador'] = $filtros['operador'];
        }

        if (!empty($filtros['permissao'])) {
            $where[] = 'p.slug = :permissao';
            $params['permissao'] = $filtros['permissao'];
        }

        $whereClause = implode(' AND ', $where);

        // Query para contar total
        $sqlCount = "SELECT COUNT(DISTINCT f.id) as total 
                     FROM administracao f
                     INNER JOIN permissoes p ON f.permissao_id = p.id
                     LEFT JOIN administracao_operadores fo ON f.id = fo.administracao_id
                     LEFT JOIN operadores o ON fo.operador_id = o.id
                     WHERE $whereClause";
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $result = $stmtCount->fetch(PDO::FETCH_ASSOC);
        $total = $result ? (int)$result['total'] : 0;

        // Query para buscar dados
        $sql = "SELECT 
                f.id,
                f.nome,
                f.apelido,
                CONCAT(f.nome, ' ', f.apelido) AS nome_completo,
                f.email,
                f.status,
                f.permitir_acesso,
                p.id AS permissao_id,
                p.nome AS permissao_nome,
                p.slug AS permissao_slug,
                COALESCE(GROUP_CONCAT(o.nome ORDER BY o.nome SEPARATOR ', '), 'Todas') AS operadores,
                COALESCE(GROUP_CONCAT(o.codigo ORDER BY o.codigo SEPARATOR ', '), '') AS operadores_codigos,
                GROUP_CONCAT(o.id) AS operadores_ids,
                f.criado_em,
                f.atualizado_em
            FROM administracao f
            INNER JOIN permissoes p ON f.permissao_id = p.id
            LEFT JOIN administracao_operadores fo ON f.id = fo.administracao_id
            LEFT JOIN operadores o ON fo.operador_id = o.id
            WHERE $whereClause
            GROUP BY f.id, f.nome, f.apelido, f.email, f.status, f.permitir_acesso, p.id, p.nome, p.slug, f.criado_em, f.atualizado_em
            ORDER BY f.nome ASC, f.apelido ASC, f.id ASC
            LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        // Executar com params primeiro (para lidar com placeholders duplicados como :nome)
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        // Bind limit e offset separadamente como inteiros
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Processar operadores_ids
        foreach ($dados as &$funcionario) {
            if (!empty($funcionario['operadores_ids'])) {
                $funcionario['operadores_ids'] = array_map('intval', explode(',', $funcionario['operadores_ids']));
            } else {
                $funcionario['operadores_ids'] = [];
            }
        }

        $totalPaginas = $porPagina > 0 ? ceil($total / $porPagina) : 0;

        return [
            'dados' => $dados,
            'total' => $total,
            'pagina' => $pagina,
            'total_paginas' => $totalPaginas,
            'por_pagina' => $porPagina
        ];
    }

    /**
     * Busca um funcionário por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        $sql = "SELECT 
                    f.id,
                    f.nome,
                    f.apelido,
                    CONCAT(f.nome, ' ', f.apelido) AS nome_completo,
                    f.email,
                    f.status,
                    f.permissao_id,
                    f.permitir_acesso,
                    p.nome AS permissao_nome,
                    p.slug AS permissao_slug,
                    GROUP_CONCAT(o.id) AS operadores_ids,
                    GROUP_CONCAT(o.nome ORDER BY o.nome SEPARATOR ', ') AS operadores_nomes,
                    GROUP_CONCAT(o.codigo ORDER BY o.codigo SEPARATOR ', ') AS operadores_codigos,
                    f.criado_em,
                    f.atualizado_em
                FROM administracao f
                INNER JOIN permissoes p ON f.permissao_id = p.id
                LEFT JOIN administracao_operadores fo ON f.id = fo.administracao_id
                LEFT JOIN operadores o ON fo.operador_id = o.id
                WHERE f.id = :id AND f.excluido_em IS NULL
                GROUP BY f.id, f.nome, f.apelido, f.email, f.status, f.permissao_id, f.permitir_acesso, p.nome, p.slug, f.criado_em, f.atualizado_em";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $funcionario = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($funcionario && !empty($funcionario['operadores_ids'])) {
            $funcionario['operadores_ids'] = array_map('intval', explode(',', $funcionario['operadores_ids']));
        } else {
            $funcionario['operadores_ids'] = [];
            $funcionario['operadores_nomes'] = 'Todas';
        }

        return $funcionario ?: false;
    }

    /**
     * Cria um novo funcionário
     * 
     * @param array $dados
     * @return int ID do funcionário criado
     */
    public function criar(array $dados): int
    {
        // Hash da senha
        $senhaHash = password_hash($dados['senha'], PASSWORD_DEFAULT);

        // Iniciar transação
        $this->pdo->beginTransaction();

        try {
            // Inserir funcionário
            $sql = "INSERT INTO administracao (nome, apelido, email, senha_hash, permissao_id, status, permitir_acesso) 
                    VALUES (:nome, :apelido, :email, :senha_hash, :permissao_id, :status, :permitir_acesso)";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'nome' => trim($dados['nome']),
                'apelido' => trim($dados['apelido']),
                'email' => trim($dados['email']),
                'senha_hash' => $senhaHash,
                'permissao_id' => (int)$dados['permissao_id'],
                'status' => $dados['status'] ?? 'ativo',
                'permitir_acesso' => $dados['permitir_acesso'] ?? 'sim'
            ]);

            $funcionarioId = (int)$this->pdo->lastInsertId();

            // Inserir relacionamentos com operadores
            if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
                $sqlOperadores = "INSERT INTO administracao_operadores (administracao_id, operador_id) VALUES (:administracao_id, :operador_id)";
                $stmtOperadores = $this->pdo->prepare($sqlOperadores);
                
                foreach ($dados['operadores'] as $operadorId) {
                    $stmtOperadores->execute([
                        'administracao_id' => $funcionarioId,
                        'operador_id' => (int)$operadorId
                    ]);
                }
            }

            $this->pdo->commit();
            return $funcionarioId;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            error_log('Erro SQL ao criar funcionário: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Atualiza um funcionário existente
     * 
     * @param int $id
     * @param array $dados
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
    {
        // Iniciar transação
        $this->pdo->beginTransaction();

        try {
            // Preparar dados para atualização
            $campos = [
                'nome' => trim($dados['nome']),
                'apelido' => trim($dados['apelido']),
                'email' => trim($dados['email']),
                'permissao_id' => (int)$dados['permissao_id'],
                'status' => $dados['status'] ?? 'ativo',
                'permitir_acesso' => $dados['permitir_acesso'] ?? 'sim'
            ];

            // Atualizar senha se fornecida
            if (!empty($dados['senha'])) {
                $campos['senha_hash'] = password_hash($dados['senha'], PASSWORD_DEFAULT);
            }

            // Construir SQL dinamicamente
            $setParts = [];
            foreach ($campos as $key => $value) {
                $setParts[] = "$key = :$key";
            }
            $setClause = implode(', ', $setParts);

            $sql = "UPDATE administracao SET $setClause WHERE id = :id AND excluido_em IS NULL";
            $campos['id'] = $id;

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($campos);

            // Atualizar relacionamentos com operadores
            // Primeiro, remover todos os relacionamentos existentes
            $sqlDelete = "DELETE FROM administracao_operadores WHERE administracao_id = :id";
            $stmtDelete = $this->pdo->prepare($sqlDelete);
            $stmtDelete->execute(['id' => $id]);

            // Depois, inserir os novos relacionamentos
            if (!empty($dados['operadores']) && is_array($dados['operadores'])) {
                $sqlOperadores = "INSERT INTO administracao_operadores (administracao_id, operador_id) VALUES (:administracao_id, :operador_id)";
                $stmtOperadores = $this->pdo->prepare($sqlOperadores);
                
                foreach ($dados['operadores'] as $operadorId) {
                    $stmtOperadores->execute([
                        'administracao_id' => $id,
                        'operador_id' => (int)$operadorId
                    ]);
                }
            }

            $this->pdo->commit();
            return true;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            error_log('Erro SQL ao atualizar funcionário: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Exclui um funcionário (hard delete)
     * 
     * @param int $id
     * @return bool
     */
    public function excluir(int $id): bool
    {
        try {
            // DELETE físico - remove o registro do banco
            $sql = "DELETE FROM administracao WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            
            // Verificar se alguma linha foi afetada
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Erro SQL ao excluir funcionário: ' . $e->getMessage());
            return false;
        }
    }
}

