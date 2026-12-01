<?php
/**
 * Model para Textos Padrões do Sistema
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class TextoPadrao
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca um texto padrão por chave
     * 
     * @param string $chave Chave única do texto
     * @return array|false
     */
    public function buscarPorChave(string $chave): array|false
    {
        try {
            $sql = "SELECT * FROM textos_padroes WHERE chave = :chave";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['chave' => $chave]);
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $resultado ?: false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar texto padrão: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista todos os textos padrões
     * 
     * @param string|null $tipo Filtrar por tipo (opcional)
     * @return array
     */
    public function listarTodos(?string $tipo = null): array
    {
        try {
            $sql = "SELECT * FROM textos_padroes";
            $params = [];
            
            if ($tipo !== null) {
                $sql .= " WHERE tipo = :tipo";
                $params['tipo'] = $tipo;
            }
            
            $sql .= " ORDER BY tipo, chave";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL ao listar textos padrões: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Atualiza um texto padrão
     * 
     * @param string $chave Chave do texto
     * @param array $dados Dados para atualizar
     * @return bool
     */
    public function atualizar(string $chave, array $dados): bool
    {
        try {
            $campos = [];
            $params = ['chave' => $chave];

            if (isset($dados['titulo'])) {
                $campos[] = 'titulo = :titulo';
                $params['titulo'] = trim($dados['titulo']);
            }
            
            if (isset($dados['conteudo'])) {
                $campos[] = 'conteudo = :conteudo';
                $params['conteudo'] = trim($dados['conteudo']);
            }
            
            if (isset($dados['descricao'])) {
                $campos[] = 'descricao = :descricao';
                $params['descricao'] = trim($dados['descricao']);
            }

            if (empty($campos)) {
                return false;
            }

            $sql = "UPDATE textos_padroes SET " . implode(', ', $campos) . " WHERE chave = :chave";
            $stmt = $this->pdo->prepare($sql);
            
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro SQL ao atualizar texto padrão: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cria um novo texto padrão
     * 
     * @param array $dados Dados do texto
     * @return int|false ID do texto criado ou false em caso de erro
     */
    public function criar(array $dados): int|false
    {
        try {
            $sql = "INSERT INTO textos_padroes (chave, tipo, titulo, conteudo, descricao) 
                    VALUES (:chave, :tipo, :titulo, :conteudo, :descricao)";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'chave' => trim($dados['chave']),
                'tipo' => trim($dados['tipo']),
                'titulo' => isset($dados['titulo']) ? trim($dados['titulo']) : null,
                'conteudo' => trim($dados['conteudo']),
                'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }

            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar texto padrão: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca texto padrão por tipo
     * 
     * @param string $tipo Tipo do texto (aviso, mensagem, notificacao)
     * @return array
     */
    public function buscarPorTipo(string $tipo): array
    {
        return $this->listarTodos($tipo);
    }
}

