<?php
/**
 * Model para Equipes
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Equipe
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria uma nova equipe
     * 
     * @param array $dados Dados da equipe
     * @return int|false ID da equipe criada ou false em caso de erro
     */
    public function criar(array $dados): int|false
    {
        try {
            $sql = "INSERT INTO equipes (nome, descricao, operador_id, lider_id, status) 
                    VALUES (:nome, :descricao, :operador_id, :lider_id, :status)";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'nome' => trim($dados['nome']),
                'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null,
                'operador_id' => (int)$dados['operador_id'],
                'lider_id' => !empty($dados['lider_id']) ? (int)$dados['lider_id'] : null,
                'status' => $dados['status'] ?? 'ativa'
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }

            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar equipe: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca uma equipe por ID
     * 
     * @param int $id ID da equipe
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        try {
            $sql = "SELECT 
                        e.*,
                        o.nome AS operador_nome,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        COUNT(em.id) AS total_membros,
                        SUM(CASE WHEN em.status = 'ativo' THEN 1 ELSE 0 END) AS membros_ativos
                    FROM equipes e
                    INNER JOIN operadores o ON e.operador_id = o.id
                    LEFT JOIN aplicacao l ON e.lider_id = l.id
                    LEFT JOIN equipe_membros em ON e.id = em.equipe_id
                    WHERE e.id = :id
                    GROUP BY e.id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $equipe = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($equipe === false) {
                return false;
            }

            // Buscar membros da equipe
            $equipe['membros'] = $this->buscarMembros($id);

            return $equipe;
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar equipe: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista equipes com filtros
     * 
     * @param array $filtros Filtros opcionais (operador_id, status)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 20): array
    {
        try {
            $offset = ($pagina - 1) * $porPagina;
            $where = [];
            $params = [];

            if (!empty($filtros['operador_id'])) {
                $where[] = 'e.operador_id = :operador_id';
                $params['operador_id'] = (int)$filtros['operador_id'];
            }

            if (!empty($filtros['status'])) {
                $where[] = 'e.status = :status';
                $params['status'] = trim($filtros['status']);
            }

            $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

            // Contar total
            $sqlCount = "SELECT COUNT(DISTINCT e.id) as total
                         FROM equipes e
                         $whereClause";
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute($params);
            $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            // Buscar dados
            $sql = "SELECT 
                        e.*,
                        o.nome AS operador_nome,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        COUNT(DISTINCT em.id) AS total_membros,
                        SUM(CASE WHEN em.status = 'ativo' THEN 1 ELSE 0 END) AS membros_ativos
                    FROM equipes e
                    INNER JOIN operadores o ON e.operador_id = o.id
                    LEFT JOIN aplicacao l ON e.lider_id = l.id
                    LEFT JOIN equipe_membros em ON e.id = em.equipe_id
                    $whereClause
                    GROUP BY e.id
                    ORDER BY e.nome ASC
                    LIMIT :limit OFFSET :offset";

            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $equipes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'dados' => $equipes,
                'total' => $total,
                'pagina' => $pagina,
                'total_paginas' => ceil($total / $porPagina),
                'por_pagina' => $porPagina
            ];
        } catch (PDOException $e) {
            error_log('Erro SQL ao listar equipes: ' . $e->getMessage());
            return [
                'dados' => [],
                'total' => 0,
                'pagina' => $pagina,
                'total_paginas' => 0,
                'por_pagina' => $porPagina
            ];
        }
    }

    /**
     * Lista equipes de um usuário específico
     * 
     * @param int $usuarioId ID do usuário
     * @return array
     */
    public function listarEquipesUsuario(int $usuarioId): array
    {
        try {
            $sql = "SELECT 
                        e.*,
                        o.nome AS operador_nome,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        COUNT(DISTINCT em.id) AS total_membros,
                        SUM(CASE WHEN em.status = 'ativo' THEN 1 ELSE 0 END) AS membros_ativos,
                        CASE WHEN e.lider_id = :usuario_id THEN 1 ELSE 0 END AS eh_lider
                    FROM equipes e
                    INNER JOIN equipe_membros em ON e.id = em.equipe_id
                    INNER JOIN operadores o ON e.operador_id = o.id
                    LEFT JOIN aplicacao l ON e.lider_id = l.id
                    WHERE em.usuario_id = :usuario_id 
                        AND em.status = 'ativo'
                        AND e.status = 'ativa'
                    GROUP BY e.id
                    ORDER BY e.nome ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['usuario_id' => $usuarioId]);
            $equipes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return $equipes;
        } catch (PDOException $e) {
            error_log('Erro SQL ao listar equipes do usuário: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Adiciona um membro à equipe
     * 
     * @param int $equipeId ID da equipe
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function adicionarMembro(int $equipeId, int $usuarioId): bool
    {
        try {
            // Verificar se já é membro
            $sqlCheck = "SELECT id FROM equipe_membros 
                        WHERE equipe_id = :equipe_id AND usuario_id = :usuario_id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(['equipe_id' => $equipeId, 'usuario_id' => $usuarioId]);
            
            if ($stmtCheck->fetch()) {
                // Se já existe, apenas reativar
                $sql = "UPDATE equipe_membros 
                        SET status = 'ativo', atualizado_em = NOW() 
                        WHERE equipe_id = :equipe_id AND usuario_id = :usuario_id";
            } else {
                // Criar novo registro
                $sql = "INSERT INTO equipe_membros (equipe_id, usuario_id, status) 
                        VALUES (:equipe_id, :usuario_id, 'ativo')";
            }

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'equipe_id' => $equipeId,
                'usuario_id' => $usuarioId
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao adicionar membro: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove um membro da equipe (marca como inativo)
     * 
     * @param int $equipeId ID da equipe
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function removerMembro(int $equipeId, int $usuarioId): bool
    {
        try {
            $sql = "UPDATE equipe_membros 
                    SET status = 'inativo', atualizado_em = NOW() 
                    WHERE equipe_id = :equipe_id AND usuario_id = :usuario_id";

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'equipe_id' => $equipeId,
                'usuario_id' => $usuarioId
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao remover membro: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca membros de uma equipe
     * 
     * @param int $equipeId ID da equipe
     * @param bool $apenasAtivos Se true, retorna apenas membros ativos
     * @return array
     */
    public function buscarMembros(int $equipeId, bool $apenasAtivos = true): array
    {
        try {
            $where = ['em.equipe_id = :equipe_id'];
            $params = ['equipe_id' => $equipeId];

            if ($apenasAtivos) {
                $where[] = "em.status = 'ativo'";
            }

            $whereClause = implode(' AND ', $where);

            $sql = "SELECT 
                        em.*,
                        CONCAT(a.nome, ' ', a.apelido) AS usuario_nome,
                        a.email AS usuario_email,
                        a.pontuacao,
                        a.nivel,
                        CASE WHEN e.lider_id = a.id THEN 1 ELSE 0 END AS eh_lider
                    FROM equipe_membros em
                    INNER JOIN aplicacao a ON em.usuario_id = a.id
                    INNER JOIN equipes e ON em.equipe_id = e.id
                    WHERE $whereClause
                    ORDER BY eh_lider DESC, a.nome ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar membros: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Verifica se um usuário é membro de uma equipe
     * 
     * @param int $equipeId ID da equipe
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function isMembro(int $equipeId, int $usuarioId): bool
    {
        try {
            $sql = "SELECT id FROM equipe_membros 
                    WHERE equipe_id = :equipe_id 
                        AND usuario_id = :usuario_id 
                        AND status = 'ativo'";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'equipe_id' => $equipeId,
                'usuario_id' => $usuarioId
            ]);

            return $stmt->fetch() !== false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao verificar membro: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza uma equipe
     * 
     * @param int $id ID da equipe
     * @param array $dados Dados para atualizar
     * @return bool
     */
    public function atualizar(int $id, array $dados): bool
    {
        try {
            $campos = [];
            $params = ['id' => $id];

            if (isset($dados['nome'])) {
                $campos[] = 'nome = :nome';
                $params['nome'] = trim($dados['nome']);
            }

            if (isset($dados['descricao'])) {
                $campos[] = 'descricao = :descricao';
                $params['descricao'] = trim($dados['descricao']);
            }

            if (isset($dados['lider_id'])) {
                $campos[] = 'lider_id = :lider_id';
                $params['lider_id'] = !empty($dados['lider_id']) ? (int)$dados['lider_id'] : null;
            }

            if (isset($dados['status'])) {
                $campos[] = 'status = :status';
                $params['status'] = trim($dados['status']);
            }

            if (empty($campos)) {
                return false;
            }

            $setClause = implode(', ', $campos);
            $sql = "UPDATE equipes SET $setClause WHERE id = :id";

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar equipe: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Exclui uma equipe (soft delete - marca como inativa)
     * 
     * @param int $id ID da equipe
     * @return bool
     */
    public function excluir(int $id): bool
    {
        try {
            $sql = "UPDATE equipes SET status = 'inativa' WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro SQL ao excluir equipe: ' . $e->getMessage());
            return false;
        }
    }
}

