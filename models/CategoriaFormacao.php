<?php
/**
 * Model de Categorias de Formação
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class CategoriaFormacao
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

        // Filtro por situação
        if (!empty($filtros['situacao'])) {
            $where[] = 'c.situacao = :situacao';
            $params[':situacao'] = $filtros['situacao'];
        }

        $whereSQL = implode(' AND ', $where);

        // Contar total de registros
        $sqlCount = "SELECT COUNT(c.id) as total 
                     FROM categorias_formacao c 
                     WHERE {$whereSQL}";

        $stmtCount = $this->pdo->prepare($sqlCount);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

        // Calcular offset
        $offset = ($pagina - 1) * $porPagina;

        // Buscar dados com contagem de formações vinculadas
        $sql = "SELECT c.*,
                       COUNT(DISTINCT f.id) as total_formacoes
                FROM categorias_formacao c
                LEFT JOIN formacao f ON f.categoria_id = c.id AND f.deleted_at IS NULL
                WHERE {$whereSQL}
                GROUP BY c.id
                ORDER BY c.criado_em DESC, c.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);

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
            'total_paginas' => max(1, (int)ceil($total / $porPagina)),
        ];
    }

    /**
     * Busca uma categoria por ID
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT c.*,
                       COUNT(DISTINCT f.id) as total_formacoes
                FROM categorias_formacao c
                LEFT JOIN formacao f ON f.categoria_id = c.id AND f.deleted_at IS NULL
                WHERE c.id = :id AND c.excluido = 0
                GROUP BY c.id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $categoria = $stmt->fetch(PDO::FETCH_ASSOC);

        return $categoria ?: null;
    }

    /**
     * Cria uma nova categoria
     */
    public function criar(array $dados): int
    {
        $sql = "INSERT INTO categorias_formacao (
                    nome, tipo, descricao, situacao
                ) VALUES (
                    :nome, :tipo, :descricao, :situacao
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nome' => $dados['nome'],
            ':tipo' => $dados['tipo'] ?? null,
            ':descricao' => $dados['descricao'] ?? null,
            ':situacao' => $dados['situacao'] ?? 'ativo',
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Atualiza uma categoria existente
     */
    public function atualizar(int $id, array $dados): bool
    {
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

        $sql = "UPDATE categorias_formacao
                SET " . implode(', ', $campos) . "
                WHERE id = :id AND excluido = 0";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Soft delete
     */
    public function excluir(int $id): bool
    {
        try {
            // Verificar se há formações vinculadas
            $sqlCheck = "SELECT COUNT(*) as total 
                         FROM formacao 
                         WHERE categoria_id = :id AND deleted_at IS NULL";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute([':id' => $id]);
            $result = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($result && (int)$result['total'] > 0) {
                throw new Exception('Não é possível excluir. Existem ' . $result['total'] . ' formação(ões) vinculada(s) a esta categoria.');
            }

            $sql = "UPDATE categorias_formacao SET excluido = 1 WHERE id = :id AND excluido = 0";
            $stmt = $this->pdo->prepare($sql);
            $sucesso = $stmt->execute([':id' => $id]);
            
            if (!$sucesso) {
                error_log("Erro ao executar UPDATE na exclusão da categoria ID: {$id}");
                return false;
            }
            
            $linhasAfetadas = $stmt->rowCount();
            if ($linhasAfetadas === 0) {
                error_log("Nenhuma linha afetada ao excluir categoria ID: {$id} - categoria pode já estar excluída");
                throw new Exception('Categoria não encontrada ou já foi excluída.');
            }
            
            return true;
        } catch (PDOException $e) {
            error_log("Erro PDO ao excluir categoria ID: {$id} - " . $e->getMessage());
            throw new Exception('Erro ao excluir categoria: ' . $e->getMessage());
        }
    }

    /**
     * Verifica se o nome já existe
     */
    public function nomeExiste(string $nome, ?int $idExcluir = null): bool
    {
        $sql = "SELECT COUNT(*) as total 
                FROM categorias_formacao 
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
     * Lista categorias ativas (para selects)
     */
    public function listarAtivas(): array
    {
        $sql = "SELECT id, nome
                FROM categorias_formacao
                WHERE situacao = 'ativo' AND excluido = 0
                ORDER BY nome ASC";

        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}


