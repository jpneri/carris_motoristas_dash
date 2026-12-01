<?php
/**
 * Model de Categorias de Recompensas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class CategoriaRecompensa
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Lista categorias com filtros e paginação
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 10): array
    {
        $where = ['c.excluido = 0'];
        $params = [];

        // Filtro por nome
        if (!empty($filtros['nome'])) {
            $where[] = 'c.nome LIKE :nome';
            $params[':nome'] = '%' . $filtros['nome'] . '%';
        }

        // Filtro por tipo
        if (!empty($filtros['tipo'])) {
            $where[] = 'c.tipo = :tipo';
            $params[':tipo'] = $filtros['tipo'];
        }

        // Filtro por situação
        if (!empty($filtros['situacao'])) {
            $where[] = 'c.situacao = :situacao';
            $params[':situacao'] = $filtros['situacao'];
        }

        $whereSQL = implode(' AND ', $where);

        // Contar total de registros
        $sqlCount = "SELECT COUNT(c.id) as total 
                     FROM categorias_recompensas c 
                     WHERE {$whereSQL}";
        
        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

        // Calcular offset
        $offset = ($pagina - 1) * $porPagina;

        // Buscar dados com estatísticas
        $sql = "SELECT c.*,
                COUNT(DISTINCT r.id) as total_recompensas,
                COUNT(DISTINCT CASE WHEN r.status = 'publicado' THEN r.id END) as recompensas_publicadas
                FROM categorias_recompensas c
                LEFT JOIN recompensas r ON r.categoria_id = c.id AND r.excluido = 0
                WHERE {$whereSQL}
                GROUP BY c.id
                ORDER BY c.criado_em DESC, c.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        
        // Bind parameters
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();
        $categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'dados' => $categorias,
            'total' => $total,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'total_paginas' => ceil($total / $porPagina)
        ];
    }

    /**
     * Busca uma categoria por ID
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT c.*,
                COUNT(DISTINCT r.id) as total_recompensas
                FROM categorias_recompensas c
                LEFT JOIN recompensas r ON r.categoria_id = c.id AND r.excluido = 0
                WHERE c.id = :id AND c.excluido = 0
                GROUP BY c.id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $categoria = $stmt->fetch(PDO::FETCH_ASSOC);

        return $categoria ?: null;
    }

    /**
     * Lista todas as categorias ativas (para selects)
     */
    public function listarAtivas(): array
    {
        $sql = "SELECT id, nome, tipo, descricao
                FROM categorias_recompensas
                WHERE situacao = 'ativo' AND excluido = 0
                ORDER BY nome ASC";

        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lista categorias ativas por tipo
     */
    public function listarAtivasPorTipo(string $tipo): array
    {
        $sql = "SELECT id, nome, descricao
                FROM categorias_recompensas
                WHERE tipo = :tipo AND situacao = 'ativo' AND excluido = 0
                ORDER BY nome ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':tipo' => $tipo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cria uma nova categoria
     */
    public function criar(array $dados): int
    {
        $sql = "INSERT INTO categorias_recompensas (
                    nome, tipo, descricao, situacao
                ) VALUES (
                    :nome, :tipo, :descricao, :situacao
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nome' => $dados['nome'],
            ':tipo' => $dados['tipo'],
            ':descricao' => $dados['descricao'] ?? '',
            ':situacao' => $dados['situacao'] ?? 'ativo'
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Atualiza uma categoria existente
     */
    public function atualizar(int $id, array $dados): bool
    {
        // Monta SQL dinamicamente apenas com campos fornecidos
        $campos = [];
        $params = [':id' => $id];

        $camposPermitidos = ['nome', 'tipo', 'descricao', 'situacao'];

        foreach ($camposPermitidos as $campo) {
            if (array_key_exists($campo, $dados)) {
                $campos[] = "{$campo} = :{$campo}";
                $params[":{$campo}"] = $dados[$campo];
            }
        }

        if (empty($campos)) {
            throw new Exception('Nenhum campo para atualizar');
        }

        $sql = "UPDATE categorias_recompensas 
                SET " . implode(', ', $campos) . " 
                WHERE id = :id AND excluido = 0";
        
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Faz soft delete de uma categoria
     */
    public function excluir(int $id): bool
    {
        // Verificar se há recompensas vinculadas
        $sqlCheck = "SELECT COUNT(*) as total 
                     FROM recompensas 
                     WHERE categoria_id = :id AND excluido = 0";
        $stmtCheck = $this->pdo->prepare($sqlCheck);
        $stmtCheck->execute([':id' => $id]);
        $result = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($result['total'] > 0) {
            throw new Exception('Não é possível excluir. Existem ' . $result['total'] . ' recompensa(s) vinculada(s) a esta categoria.');
        }

        $sql = "UPDATE categorias_recompensas SET excluido = 1 WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Verifica se o nome da categoria já existe
     */
    public function nomeExiste(string $nome, ?int $idExcluir = null): bool
    {
        $sql = "SELECT COUNT(*) as total 
                FROM categorias_recompensas 
                WHERE nome = :nome AND excluido = 0";
        
        $params = [':nome' => $nome];
        
        if ($idExcluir !== null) {
            $sql .= " AND id != :id";
            $params[':id'] = $idExcluir;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result['total'] > 0;
    }

    /**
     * Obtém estatísticas gerais
     */
    public function obterEstatisticas(): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_categorias,
                    COUNT(CASE WHEN situacao = 'ativo' THEN 1 END) as categorias_ativas,
                    COUNT(CASE WHEN situacao = 'inativo' THEN 1 END) as categorias_inativas
                FROM categorias_recompensas
                WHERE excluido = 0";

        $stmt = $this->pdo->query($sql);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

