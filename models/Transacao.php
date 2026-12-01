<?php
/**
 * Model para Transações de Moedas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Transacao
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Cria uma nova transação
     * 
     * @param int $usuarioId ID do usuário
     * @param array $dados Dados da transação
     * @return int|false ID da transação criada ou false em caso de erro
     */
    public function criar(int $usuarioId, array $dados): int|false
    {
        try {
            // Validar tipo
            $tipo = strtolower(trim($dados['tipo']));
            if (!in_array($tipo, ['ganho', 'gasto'])) {
                error_log('Tipo de transação inválido: ' . $tipo);
                return false;
            }

            // Validar moeda
            $moeda = strtolower(trim($dados['moeda']));
            if (!in_array($moeda, ['diamante', 'estrela'])) {
                error_log('Tipo de moeda inválido: ' . $moeda);
                return false;
            }

            // Preparar referência JSON
            $referenciaJson = null;
            if (isset($dados['referencia']) && is_array($dados['referencia'])) {
                $referenciaJson = json_encode($dados['referencia'], JSON_UNESCAPED_UNICODE);
            }

            $sql = "INSERT INTO transacoes_moedas (
                        usuario_id, tipo, categoria, titulo, descricao, 
                        valor, moeda, referencia, status, data
                    ) VALUES (
                        :usuario_id, :tipo, :categoria, :titulo, :descricao,
                        :valor, :moeda, :referencia, :status, :data
                    )";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'usuario_id' => $usuarioId,
                'tipo' => $tipo,
                'categoria' => trim($dados['categoria']),
                'titulo' => trim($dados['titulo']),
                'descricao' => isset($dados['descricao']) ? trim($dados['descricao']) : null,
                'valor' => abs((int)$dados['valor']), // Sempre positivo
                'moeda' => $moeda,
                'referencia' => $referenciaJson,
                'status' => isset($dados['status']) ? strtolower(trim($dados['status'])) : 'confirmado',
                'data' => isset($dados['data']) ? $dados['data'] : date('Y-m-d H:i:s')
            ]);

            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }

            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar transação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista transações de um usuário com filtros e paginação
     * 
     * @param int $usuarioId ID do usuário
     * @param array $filtros Filtros opcionais (tipo, categoria, moeda, status)
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(int $usuarioId, array $filtros = [], int $pagina = 1, int $porPagina = 20): array
    {
        try {
            // Verificar se a tabela existe
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'transacoes_moedas'");
            if ($checkTable->rowCount() === 0) {
                // Tabela não existe, retornar array vazio
                error_log('Tabela transacoes_moedas não existe no banco de dados');
                return [
                    'dados' => [],
                    'total' => 0,
                    'pagina' => $pagina,
                    'total_paginas' => 0,
                    'por_pagina' => $porPagina
                ];
            }
            
            $offset = ($pagina - 1) * $porPagina;
            $where = ['usuario_id = :usuario_id'];
            $params = ['usuario_id' => $usuarioId];

            // Aplicar filtros
            if (!empty($filtros['tipo'])) {
                $where[] = 'tipo = :tipo';
                $params['tipo'] = strtolower(trim($filtros['tipo']));
            }

            if (!empty($filtros['categoria'])) {
                $where[] = 'categoria = :categoria';
                $params['categoria'] = trim($filtros['categoria']);
            }

            if (!empty($filtros['moeda'])) {
                $where[] = 'moeda = :moeda';
                $params['moeda'] = strtolower(trim($filtros['moeda']));
            }

            if (!empty($filtros['status'])) {
                $where[] = 'status = :status';
                $params['status'] = strtolower(trim($filtros['status']));
            }

            $whereClause = implode(' AND ', $where);

            // Query para contar total
            $sqlCount = "SELECT COUNT(*) as total 
                         FROM transacoes_moedas 
                         WHERE $whereClause";
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute($params);
            $result = $stmtCount->fetch(PDO::FETCH_ASSOC);
            $total = $result ? (int)$result['total'] : 0;

            // Query para buscar dados
            $sql = "SELECT 
                    id,
                    tipo,
                    categoria,
                    titulo,
                    descricao,
                    valor,
                    moeda,
                    referencia,
                    status,
                    data,
                    DATE_FORMAT(data, '%d %b %Y') AS data_formatada,
                    created_at,
                    updated_at
                FROM transacoes_moedas
                WHERE $whereClause
                ORDER BY data DESC, id DESC
                LIMIT :limit OFFSET :offset";

            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Processar referência JSON e formatar data
            $mesesPt = ['Jan' => 'Jan', 'Feb' => 'Fev', 'Mar' => 'Mar', 'Apr' => 'Abr', 
                       'May' => 'Mai', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Ago',
                       'Sep' => 'Set', 'Oct' => 'Out', 'Nov' => 'Nov', 'Dec' => 'Dez'];
            
            foreach ($dados as &$transacao) {
                if (!empty($transacao['referencia'])) {
                    $transacao['referencia'] = json_decode($transacao['referencia'], true);
                } else {
                    $transacao['referencia'] = null;
                }
                
                // Garantir formato de data correto e converter para português
                if (!empty($transacao['data'])) {
                    $dataObj = new DateTime($transacao['data']);
                    $transacao['data'] = $dataObj->format('Y-m-d H:i:s');
                    
                    // Converter data_formatada para português
                    if (!empty($transacao['data_formatada'])) {
                        foreach ($mesesPt as $en => $pt) {
                            $transacao['data_formatada'] = str_replace($en, $pt, $transacao['data_formatada']);
                        }
                    } else {
                        // Se não veio do banco, formatar manualmente
                        $mesNum = (int)$dataObj->format('n');
                        $mesesNomes = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 
                                      'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
                        $transacao['data_formatada'] = $dataObj->format('d') . ' ' . $mesesNomes[$mesNum] . ' ' . $dataObj->format('Y');
                    }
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
        } catch (PDOException $e) {
            error_log('Erro SQL em Transacao::listar(): ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Calcula resumo de ganhos e gastos de um usuário
     * 
     * @param int $usuarioId ID do usuário
     * @return array Resumo com totais de ganhos e gastos por moeda
     */
    public function calcularResumo(int $usuarioId): array
    {
        try {
            // Verificar se a tabela existe
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'transacoes_moedas'");
            if ($checkTable->rowCount() === 0) {
                // Tabela não existe, retornar valores zerados
                error_log('Tabela transacoes_moedas não existe no banco de dados');
                return [
                    'total_ganhos' => ['diamante' => 0, 'estrela' => 0],
                    'total_gastos' => ['diamante' => 0, 'estrela' => 0]
                ];
            }
            
            $sql = "SELECT 
                    tipo,
                    moeda,
                    SUM(valor) as total
                FROM transacoes_moedas
                WHERE usuario_id = :usuario_id AND status = 'confirmado'
                GROUP BY tipo, moeda";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['usuario_id' => $usuarioId]);
            $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $resumo = [
                'total_ganhos' => ['diamante' => 0, 'estrela' => 0],
                'total_gastos' => ['diamante' => 0, 'estrela' => 0]
            ];

            foreach ($resultados as $row) {
                $tipo = $row['tipo'];
                $moeda = $row['moeda'];
                $total = (int)$row['total'];

                if ($tipo === 'ganho') {
                    $resumo['total_ganhos'][$moeda] = $total;
                } else {
                    $resumo['total_gastos'][$moeda] = $total;
                }
            }

            return $resumo;
        } catch (PDOException $e) {
            error_log('Erro SQL ao calcular resumo: ' . $e->getMessage());
            return [
                'total_ganhos' => ['diamante' => 0, 'estrela' => 0],
                'total_gastos' => ['diamante' => 0, 'estrela' => 0]
            ];
        }
    }

    /**
     * Calcula o saldo atual de moedas baseado no saldo inicial + transações
     * 
     * @param int $usuarioId ID do usuário
     * @param int $saldoInicialDiamante Saldo inicial de diamantes da tabela aplicacao
     * @param int $saldoInicialEstrela Saldo inicial de estrelas da tabela aplicacao
     * @return array ['diamante' => int, 'estrela' => int]
     */
    public function calcularSaldoAtual(int $usuarioId, int $saldoInicialDiamante = 0, int $saldoInicialEstrela = 0): array
    {
        try {
            $resumo = $this->calcularResumo($usuarioId);
            
            $saldoAtual = [
                'diamante' => max(0, $saldoInicialDiamante + $resumo['total_ganhos']['diamante'] - $resumo['total_gastos']['diamante']),
                'estrela' => max(0, $saldoInicialEstrela + $resumo['total_ganhos']['estrela'] - $resumo['total_gastos']['estrela'])
            ];

            return $saldoAtual;
        } catch (PDOException $e) {
            error_log('Erro SQL ao calcular saldo atual: ' . $e->getMessage());
            return [
                'diamante' => max(0, $saldoInicialDiamante),
                'estrela' => max(0, $saldoInicialEstrela)
            ];
        }
    }
}

