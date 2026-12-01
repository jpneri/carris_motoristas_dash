<?php
/**
 * Model para Configurações de Operadores
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class OperadorConfig
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca configuração de operadores
     * Retorna o primeiro registro (só deve haver um)
     * 
     * @return array|null
     */
    public function buscar(): ?array
    {
        try {
            $sql = "SELECT * FROM operadores_config ORDER BY id ASC LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Se não existir, criar um registro padrão
            if (!$result) {
                $this->criarPadrao();
                return $this->buscar();
            }
            
            return $result;
        } catch (PDOException $e) {
            error_log('Erro ao buscar configuração de operadores: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Atualiza configuração de operadores
     * 
     * @param array $dados ['area1', 'area2', 'area3', 'area4']
     * @return bool
     */
    public function atualizar(array $dados): bool
    {
        try {
            error_log('[OperadorConfig] atualizar: Iniciando atualização');
            error_log('[OperadorConfig] atualizar: Dados recebidos: ' . json_encode($dados));
            
            $config = $this->buscar();
            
            // Se não existir, criar primeiro
            if (!$config) {
                error_log('[OperadorConfig] atualizar: Configuração não encontrada, criando padrão');
                $this->criarPadrao();
                $config = $this->buscar();
            }
            
            if (!$config || !isset($config['id'])) {
                error_log('[OperadorConfig] atualizar: Erro - Configuração não encontrada após criar padrão');
                return false;
            }
            
            error_log('[OperadorConfig] atualizar: Configuração encontrada, ID: ' . $config['id']);

            $campos = [];
            $params = [];

            if (isset($dados['area1'])) {
                $campos[] = 'area1 = :area1';
                $params[':area1'] = trim($dados['area1']);
                error_log('[OperadorConfig] atualizar: area1 = ' . trim($dados['area1']));
            }

            if (isset($dados['area2'])) {
                $campos[] = 'area2 = :area2';
                $params[':area2'] = trim($dados['area2']);
                error_log('[OperadorConfig] atualizar: area2 = ' . trim($dados['area2']));
            }

            if (isset($dados['area3'])) {
                $campos[] = 'area3 = :area3';
                $params[':area3'] = trim($dados['area3']);
                error_log('[OperadorConfig] atualizar: area3 = ' . trim($dados['area3']));
            }

            if (isset($dados['area4'])) {
                $campos[] = 'area4 = :area4';
                $params[':area4'] = trim($dados['area4']);
                error_log('[OperadorConfig] atualizar: area4 = ' . trim($dados['area4']));
            }

            if (empty($campos)) {
                error_log('[OperadorConfig] atualizar: Nenhum campo para atualizar');
                return false;
            }

            $campos[] = 'updated_at = NOW()';
            $sql = "UPDATE operadores_config SET " . implode(', ', $campos) . " WHERE id = :id";
            $params[':id'] = $config['id'];
            
            error_log('[OperadorConfig] atualizar: SQL: ' . $sql);
            error_log('[OperadorConfig] atualizar: Parâmetros: ' . json_encode($params));
            
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute($params);
            
            if ($resultado) {
                error_log('[OperadorConfig] atualizar: Atualização executada com sucesso');
            } else {
                error_log('[OperadorConfig] atualizar: Falha ao executar UPDATE');
                $errorInfo = $stmt->errorInfo();
                error_log('[OperadorConfig] atualizar: Erro PDO: ' . json_encode($errorInfo));
            }
            
            return $resultado;
        } catch (PDOException $e) {
            error_log('[OperadorConfig] atualizar: Exceção PDO: ' . $e->getMessage());
            error_log('[OperadorConfig] atualizar: Stack trace: ' . $e->getTraceAsString());
            return false;
        }
    }

    /**
     * Cria registro padrão se não existir
     * 
     * @return bool
     */
    private function criarPadrao(): bool
    {
        try {
            $sql = "INSERT INTO operadores_config (area1, area2, area3, area4) 
                    VALUES ('Viação Alvorada', 'Rodoviária de Lisboa', 'Transportes Sul do Tejo', 'Alsa Todi')";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute();
        } catch (PDOException $e) {
            error_log('Erro ao criar configuração padrão de operadores: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Retorna operadores configurados nas áreas
     *
     * @return array
     */
    public function listarOperadoresConfigurados(): array
    {
        $config = $this->buscar();
        if (!$config) {
            return [];
        }

        $nomes = [];
        foreach ($config as $campo => $valor) {
            if (preg_match('/^area(\d+)$/i', $campo, $matches)) {
                $nome = trim($valor);
                if ($nome === '') {
                    continue;
                }
                $nomes[(int)$matches[1]] = $nome;
            }
        }

        if (empty($nomes)) {
            return [];
        }

        ksort($nomes);

        $placeholders = implode(',', array_fill(0, count($nomes), '?'));
        $stmt = $this->pdo->prepare("SELECT id, nome, codigo FROM operadores WHERE nome IN ($placeholders) AND ativo = 1");
        $stmt->execute(array_values($nomes));
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $mapaExistentes = [];
        foreach ($resultados as $linha) {
            $mapaExistentes[$linha['nome']] = [
                'id' => (int)$linha['id'],
                'nome' => $linha['nome'],
                'codigo' => $linha['codigo'] ?? null
            ];
        }

        $operadores = [];
        foreach ($nomes as $nome) {
            if (isset($mapaExistentes[$nome])) {
                $operadores[] = $mapaExistentes[$nome];
                continue;
            }

            $codigo = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $nome));
            $codigo = trim($codigo, '_') ?: 'operador';

            $insert = $this->pdo->prepare("INSERT INTO operadores (nome, codigo, ativo) VALUES (:nome, :codigo, 1)");
            $insert->execute([
                ':nome' => $nome,
                ':codigo' => $codigo
            ]);
            $novoId = (int)$this->pdo->lastInsertId();

            if ($novoId > 0) {
                $operadores[] = [
                    'id' => $novoId,
                    'nome' => $nome,
                    'codigo' => $codigo
                ];
            }
        }

        return $operadores;
    }

    /**
     * Busca um operador ativo pelo nome (case insensitive)
     *
     * @param string $nome
     * @return array|null
     */
    private function buscarOperadorPorNome(string $nome): ?array
    {
        try {
            $sql = "SELECT id, codigo FROM operadores WHERE LOWER(nome) = LOWER(:nome) AND ativo = 1 LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':nome' => $nome]);
            $registro = $stmt->fetch(PDO::FETCH_ASSOC);
            return $registro ?: null;
        } catch (PDOException $e) {
            error_log('[OperadorConfig] buscarOperadorPorNome: ' . $e->getMessage());
            return null;
        }
    }
}
