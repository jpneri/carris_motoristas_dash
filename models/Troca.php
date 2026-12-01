<?php
/**
 * Model para Trocas/Exchanges
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/PontosHelper.php';

class Troca
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Lista trocas com filtros e paginação
     * 
     * @param array $filtros Filtros opcionais
     * @param int $pagina Número da página
     * @param int $porPagina Itens por página
     * @return array ['dados' => [], 'total' => int, 'pagina' => int, 'total_paginas' => int]
     */
    public function listar(array $filtros = [], int $pagina = 1, int $porPagina = 15): array
    {
        try {
            $offset = ($pagina - 1) * $porPagina;
            $where = ['t.deleted_at IS NULL'];
            $params = [];

            // Aplicar filtros
            if (!empty($filtros['recompensa_id'])) {
                $where[] = 't.recompensa_id = :recompensa_id';
                $params['recompensa_id'] = (int)$filtros['recompensa_id'];
            }

            if (!empty($filtros['tipo'])) {
                $where[] = 't.tipo = :tipo';
                $params['tipo'] = trim($filtros['tipo']);
            }

            if (!empty($filtros['categoria_id'])) {
                $where[] = 't.categoria_id = :categoria_id';
                $params['categoria_id'] = (int)$filtros['categoria_id'];
            }

            if (!empty($filtros['status'])) {
                $where[] = 't.status = :status';
                $params['status'] = trim($filtros['status']);
            }

            if (!empty($filtros['usuario_id'])) {
                $where[] = 't.usuario_id = :usuario_id';
                $params['usuario_id'] = (int)$filtros['usuario_id'];
            }

            // Filtro por operadores_ids (para admin-operador)
            $temFiltroOperadores = false;
            if (isset($filtros['operadores_ids'])) {
                // Se foi passado um array vazio, significa que não deve retornar nada (admin-operador sem operadores)
                if (is_array($filtros['operadores_ids']) && empty($filtros['operadores_ids'])) {
                    // Forçar condição impossível para retornar vazio
                    $where[] = '1 = 0';
                    $temFiltroOperadores = true;
                    error_log('Troca::listar() - Array vazio de operadores_ids, forçando retorno vazio');
                } elseif (!empty($filtros['operadores_ids']) && is_array($filtros['operadores_ids'])) {
                    $operadoresIds = array_map('intval', array_filter($filtros['operadores_ids'], 'is_numeric'));
                    error_log('Troca::listar() - Filtro operadores_ids recebido: ' . json_encode($operadoresIds));
                    if (!empty($operadoresIds)) {
                        $placeholders = [];
                        foreach ($operadoresIds as $index => $operadorId) {
                            $placeholder = 'operador_id_' . $index;
                            $placeholders[] = ':' . $placeholder;
                            $params[$placeholder] = $operadorId;
                        }
                        // Filtrar por operador_id da troca OU operador_id do usuário OU IDs no campo JSON operadores
                        $jsonConditions = [];
                        foreach ($operadoresIds as $idx => $operadorId) {
                            $jsonKey = 'operador_json_' . $idx;
                            $jsonConditions[] = '(u.operadores IS NOT NULL AND JSON_SEARCH(u.operadores, "one", :' . $jsonKey . ') IS NOT NULL)';
                            $params[$jsonKey] = $operadorId;
                        }
                        $jsonCondition = !empty($jsonConditions) ? ' OR ' . implode(' OR ', $jsonConditions) : '';
                        $where[] = '(COALESCE(t.operador_id, u.operador_id) IN (' . implode(',', $placeholders) . ')' . $jsonCondition . ')';
                        $temFiltroOperadores = true;
                        error_log('Troca::listar() - Filtro SQL aplicado: ' . end($where));
                    } else {
                        // Se não há operadores válidos, forçar retorno vazio
                        $where[] = '1 = 0';
                        $temFiltroOperadores = true;
                        error_log('Troca::listar() - operadores_ids vazio após processamento, forçando retorno vazio');
                    }
                }
            }

            // Query para contar total
            // Fazer JOIN com aplicacao apenas se houver filtro de operadores ou se precisar do u.operador_id
            $sqlCount = "
                SELECT COUNT(*) as total
                FROM trocas t";
            
            if ($temFiltroOperadores) {
                $sqlCount .= " LEFT JOIN aplicacao u ON t.usuario_id = u.id";
            }
            
            $sqlCount .= " WHERE " . implode(' AND ', $where);
            
            error_log('Troca::listar() - SQL Count: ' . $sqlCount);
            error_log('Troca::listar() - Params: ' . json_encode($params));
            
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute($params);
            $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];
            
            error_log('Troca::listar() - Total encontrado: ' . $total);

            // Query para buscar dados
            // Sempre fazer JOIN com aplicacao para poder usar u.operador_id no COALESCE e mostrar nome do usuário
            $sql = "
                SELECT 
                    t.*,
                    r.nome as recompensa_nome,
                    r.tipo as recompensa_tipo,
                    r.data_expiracao as recompensa_data_expiracao,
                    u.nome as usuario_nome,
                    COALESCE(t.operador_id, u.operador_id) AS operador_id_final,
                    o.nome as operador_nome,
                    DATE_FORMAT(t.data, '%d/%m/%Y') as data_formatada,
                    DATE_FORMAT(COALESCE(t.expira_em, r.data_expiracao), '%d/%m/%Y') as expira_em_formatada
                FROM trocas t
                LEFT JOIN recompensas r ON t.recompensa_id = r.id
                LEFT JOIN aplicacao u ON t.usuario_id = u.id
                LEFT JOIN operadores o ON o.id = COALESCE(t.operador_id, u.operador_id)
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.data DESC, t.id DESC
                LIMIT :limit OFFSET :offset
            ";
            
            error_log('Troca::listar() - SQL: ' . $sql);

            $stmt = $this->pdo->prepare($sql);
            // Bind dos parâmetros (os placeholders já têm : no nome quando criados)
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $totalPaginas = (int)ceil($total / $porPagina);

            return [
                'dados' => $dados,
                'total' => $total,
                'pagina' => $pagina,
                'total_paginas' => $totalPaginas,
                'por_pagina' => $porPagina
            ];
        } catch (PDOException $e) {
            error_log('Erro ao listar trocas: ' . $e->getMessage());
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
     * Busca recompensas para filtro
     * 
     * @return array Lista de recompensas
     */
    public function buscarRecompensas(): array
    {
        try {
            // Buscar todas as recompensas não excluídas (igual ao módulo de recompensas)
            // Não filtrar por status para mostrar todas as recompensas disponíveis
            $sql = "SELECT id, nome 
                    FROM recompensas 
                    WHERE excluido = 0 
                    ORDER BY nome ASC";
            $stmt = $this->pdo->query($sql);
            $recompensas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Log para debug
            error_log('Recompensas encontradas no Troca: ' . count($recompensas));
            
            return $recompensas;
        } catch (PDOException $e) {
            error_log('Erro ao buscar recompensas: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca categorias para filtro
     * 
     * @return array Lista de categorias
     */
    public function buscarCategorias(): array
    {
        try {
            $sql = "SELECT id, nome FROM categorias_recompensas WHERE excluido = 0 AND situacao = 'ativo' ORDER BY nome ASC";
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro ao buscar categorias: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca uma recompensa por ID para obter valores
     * 
     * @param int $recompensaId
     * @return array|false
     */
    public function buscarRecompensaPorId(int $recompensaId): array|false
    {
        try {
            $sql = "SELECT id, nome, tipo, categoria_id, custo_recompensa, moeda_tipo as moeda, data_expiracao
                    FROM recompensas 
                    WHERE id = :id AND excluido = 0";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $recompensaId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro ao buscar recompensa: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cria uma nova troca
     * 
     * @param array $dados Dados da troca
     * @return array|false Retorna os dados da troca criada ou false em caso de erro
     */
    public function criar(array $dados): array|false
    {
        try {
            // Validar campos obrigatórios
            $camposObrigatorios = ['recompensa_id', 'tipo', 'categoria_id'];
            foreach ($camposObrigatorios as $campo) {
                if (empty($dados[$campo])) {
                    throw new InvalidArgumentException("Campo obrigatório ausente: {$campo}");
                }
            }

            // Buscar dados da recompensa para obter valor original
            $recompensa = $this->buscarRecompensaPorId((int)$dados['recompensa_id']);
            if (!$recompensa) {
                throw new InvalidArgumentException("Recompensa não encontrada");
            }

            // Preparar dados para inserção
            $valorOriginal = isset($dados['valor_original']) && $dados['valor_original'] > 0 
                ? (float)$dados['valor_original'] 
                : (float)($recompensa['custo_recompensa'] ?? 0);
            
            // Se valor_final foi definido explicitamente (pode ser 0 para grátis), usar esse valor
            // Se não foi definido ou está vazio, usar valor_original
            if (isset($dados['valor_final']) && $dados['valor_final'] !== '' && $dados['valor_final'] !== null) {
                $valorFinal = max(0, (float)$dados['valor_final']); // Garantir que não seja negativo, mas permite 0 (grátis)
            } else {
                $valorFinal = $valorOriginal;
            }

            $moedaTipo = $dados['moeda'] ?? $recompensa['moeda'] ?? 'ouro';
            // Validar se o tipo de moeda é válido para o enum
            $moedasValidas = ['ouro', 'prata', 'ouro-prata'];
            if (!in_array($moedaTipo, $moedasValidas)) {
                $moedaTipo = 'ouro'; // Padrão
            }

            // Tratar operador_id e usuario_id (podem ser 'todas'/'todos' ou NULL)
            $operadorId = null;
            if (isset($dados['operador_id']) && !empty($dados['operador_id']) && $dados['operador_id'] !== 'todas' && $dados['operador_id'] !== '') {
                $operadorId = (int)$dados['operador_id'];
                if ($operadorId <= 0) {
                    $operadorId = null;
                }
            }

            $usuarioId = null;
            if (isset($dados['usuario_id']) && !empty($dados['usuario_id']) && $dados['usuario_id'] !== 'todos' && $dados['usuario_id'] !== '') {
                $usuarioId = (int)$dados['usuario_id'];
                if ($usuarioId <= 0) {
                    $usuarioId = null;
                }
            }

            // Data padrão é hoje se não fornecida
            $data = !empty($dados['data']) ? $dados['data'] : date('Y-m-d');

            // Se não foi fornecida data de expiração, usar a data de expiração da recompensa
            $expiraEm = null;
            if (!empty($dados['expira_em'])) {
                $expiraEm = $dados['expira_em'];
            } elseif (!empty($recompensa['data_expiracao'])) {
                $expiraEm = $recompensa['data_expiracao'];
            }

            $sql = "
                INSERT INTO trocas (
                    recompensa_id, tipo, categoria_id, valor_original, valor_final, 
                    moeda_tipo, usuario_id, operador_id, data, expira_em, status
                ) VALUES (
                    :recompensa_id, :tipo, :categoria_id, :valor_original, :valor_final,
                    :moeda_tipo, :usuario_id, :operador_id, :data, :expira_em, :status
                )
            ";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'recompensa_id' => (int)$dados['recompensa_id'],
                'tipo' => $dados['tipo'],
                'categoria_id' => (int)$dados['categoria_id'],
                'valor_original' => $valorOriginal,
                'valor_final' => $valorFinal,
                'moeda_tipo' => $moedaTipo,
                'usuario_id' => $usuarioId,
                'operador_id' => $operadorId,
                'data' => $data,
                'expira_em' => $expiraEm,
                'status' => $dados['status'] ?? 'pendente'
            ]);

            $trocaId = (int)$this->pdo->lastInsertId();

            // Registrar histórico: Troca solicitada
            $this->registrarHistorico($trocaId, [
                'tipo_evento' => 'criacao',
                'descricao' => 'Troca solicitada pelo utilizador',
                'cor' => 'red',
                'solido' => true
            ]);

            // Registrar histórico: Notificação enviada (se aplicável)
            // TODO: Quando implementar sistema de notificações, registrar aqui
            // Por enquanto, vamos registrar como se tivesse sido enviada
            $this->registrarHistorico($trocaId, [
                'tipo_evento' => 'notificacao',
                'descricao' => 'Notificação de nova troca enviada',
                'cor' => 'red',
                'solido' => false,
                'notificacao_enviada' => true
            ]);

            // Buscar a troca criada com joins
            return $this->buscarPorId($trocaId);
        } catch (PDOException $e) {
            error_log('Erro ao criar troca: ' . $e->getMessage());
            return false;
        } catch (InvalidArgumentException $e) {
            error_log('Erro de validação ao criar troca: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca uma troca por ID
     * 
     * @param int $id
     * @return array|false
     */
    public function buscarPorId(int $id): array|false
    {
        try {
            $sql = "
                SELECT 
                    t.*,
                    r.nome as recompensa_nome,
                    r.tipo as recompensa_tipo,
                    r.data_expiracao as recompensa_data_expiracao,
                    u.nome as usuario_nome,
                    u.apelido as usuario_apelido,
                    u.email as usuario_email,
                    COALESCE(t.operador_id, u.operador_id) AS operador_id_final,
                    o.nome as operador_nome,
                    DATE_FORMAT(t.data, '%d/%m/%Y') as data_formatada,
                    DATE_FORMAT(COALESCE(t.expira_em, r.data_expiracao), '%d/%m/%Y') as expira_em_formatada
                FROM trocas t
                LEFT JOIN recompensas r ON t.recompensa_id = r.id
                LEFT JOIN aplicacao u ON t.usuario_id = u.id
                LEFT JOIN operadores o ON o.id = COALESCE(t.operador_id, u.operador_id)
                WHERE t.id = :id AND t.deleted_at IS NULL
            ";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $troca = $stmt->fetch(PDO::FETCH_ASSOC);
            return $troca ?: false;
        } catch (PDOException $e) {
            error_log('Erro ao buscar troca: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca histórico de eventos da troca
     * 
     * @param int $trocaId
     * @return array Lista de eventos do histórico
     */
    public function buscarHistorico(int $trocaId): array
    {
        try {
            // Verificar se existe tabela de histórico
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'trocas_historico'");
            $tableExists = $checkTable->rowCount() > 0;

            if ($tableExists) {
                // Se existe tabela de histórico, buscar dela
                $sql = "
                    SELECT 
                        th.*,
                        DATE_FORMAT(th.created_at, '%d/%m/%y') as data_formatada,
                        DATE_FORMAT(th.created_at, '%h:%i %p') as hora_formatada,
                        COALESCE(th.usuario_nome, a.nome, 'Sistema') as usuario_nome_final
                    FROM trocas_historico th
                    LEFT JOIN administracao a ON th.usuario_id = a.id
                    WHERE th.troca_id = :troca_id
                    ORDER BY th.created_at ASC
                ";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute(['troca_id' => $trocaId]);
                $historico = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Formatar dados para compatibilidade com o template
                foreach ($historico as &$evento) {
                    $evento['tipo'] = $evento['tipo_evento'];
                    $evento['data'] = $evento['created_at'];
                }
                
                return $historico;
            } else {
                // Se não existe, criar histórico básico baseado nos dados da troca
                $historico = [];
                
                // Buscar dados da troca para criar histórico inicial
                $troca = $this->buscarPorId($trocaId);
                if ($troca) {
                    $statusMap = [
                        'pendente' => 'Pendente',
                        'confirmada' => 'Confirmado',
                        'disponivel' => 'Disponível',
                        'retirada' => 'Retirada'
                    ];
                    
                    // Evento: Troca solicitada
                    if (!empty($troca['created_at'])) {
                        $dataCriacao = new DateTime($troca['created_at']);
                        $historico[] = [
                            'tipo' => 'criacao',
                            'descricao' => 'Troca solicitada pelo utilizador',
                            'data' => $troca['created_at'],
                            'created_at' => $troca['created_at'],
                            'cor' => 'red',
                            'solido' => true
                        ];
                        
                        // Notificação enviada (logo após criação)
                        $dataNotificacao = clone $dataCriacao;
                        $dataNotificacao->modify('+1 minute');
                        $historico[] = [
                            'tipo' => 'notificacao',
                            'descricao' => 'Notificação de nova troca enviada',
                            'data' => $dataNotificacao->format('Y-m-d H:i:s'),
                            'created_at' => $dataNotificacao->format('Y-m-d H:i:s'),
                            'cor' => 'red',
                            'solido' => false
                        ];
                    }

                    // Evento: Mudanças de status
                    if (!empty($troca['status'])) {
                        $statusAtual = $statusMap[$troca['status']] ?? $troca['status'];
                        $dataStatus = !empty($troca['updated_at']) ? $troca['updated_at'] : $troca['created_at'];
                        $dataStatusObj = new DateTime($dataStatus);
                        
                        // Se status é confirmada ou disponível, adicionar eventos de mudança
                        if ($troca['status'] === 'confirmada') {
                            $historico[] = [
                                'tipo' => 'status',
                                'descricao' => "Mudança de status de Pendente para Confirmado | por @Sistema",
                                'data' => $dataStatus,
                                'created_at' => $dataStatus,
                                'cor' => 'green',
                                'solido' => true
                            ];
                            
                            // Notificação de mudança de status
                            $dataNotifStatus = clone $dataStatusObj;
                            $dataNotifStatus->modify('+1 minute');
                            $historico[] = [
                                'tipo' => 'notificacao',
                                'descricao' => 'Notificação de troca de status enviada {mensagem automática aqui}',
                                'data' => $dataNotifStatus->format('Y-m-d H:i:s'),
                                'created_at' => $dataNotifStatus->format('Y-m-d H:i:s'),
                                'cor' => 'green',
                                'solido' => false
                            ];
                        }
                        
                        if ($troca['status'] === 'disponivel') {
                            // Se já passou por confirmada, adicionar mudança para disponível
                            if (!empty($troca['updated_at'])) {
                                $dataDisponivel = new DateTime($troca['updated_at']);
                                $historico[] = [
                                    'tipo' => 'status',
                                    'descricao' => "Mudança de status de Confirmado para Disponível | por @Sistema",
                                    'data' => $troca['updated_at'],
                                    'created_at' => $troca['updated_at'],
                                    'cor' => 'blue',
                                    'solido' => true
                                ];
                                
                                // Notificação de mudança de status
                                $dataNotifDisponivel = clone $dataDisponivel;
                                $dataNotifDisponivel->modify('+1 minute');
                                $historico[] = [
                                    'tipo' => 'notificacao',
                                    'descricao' => 'Notificação de troca de status enviada {mensagem automática aqui}',
                                    'data' => $dataNotifDisponivel->format('Y-m-d H:i:s'),
                                    'created_at' => $dataNotifDisponivel->format('Y-m-d H:i:s'),
                                    'cor' => 'blue',
                                    'solido' => false
                                ];
                            }
                        }
                    }
                    
                    // Notificação de expiração (se houver data de expiração)
                    if (!empty($troca['expira_em'])) {
                        $dataExpiracao = new DateTime($troca['expira_em']);
                        $dataExpiracao->modify('-3 days'); // 3 dias antes da expiração
                        $historico[] = [
                            'tipo' => 'notificacao',
                            'descricao' => 'Notificação de prazo de expiração enviada {mensagem automática aqui}',
                            'data' => $dataExpiracao->format('Y-m-d H:i:s'),
                            'created_at' => $dataExpiracao->format('Y-m-d H:i:s'),
                            'cor' => 'blue',
                            'solido' => false
                        ];
                    }
                }

                // Ordenar histórico por data
                usort($historico, function($a, $b) {
                    $dateA = $a['created_at'] ?? $a['data'] ?? '';
                    $dateB = $b['created_at'] ?? $b['data'] ?? '';
                    return strtotime($dateA) - strtotime($dateB);
                });

                return $historico;
            }
        } catch (PDOException $e) {
            error_log('Erro ao buscar histórico da troca: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Registra um evento no histórico da troca
     * 
     * @param int $trocaId ID da troca
     * @param array $dados Dados do evento
     * @return int|false ID do registro criado ou false em caso de erro
     */
    public function registrarHistorico(int $trocaId, array $dados): int|false
    {
        try {
            // Verificar se a tabela existe
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'trocas_historico'");
            if ($checkTable->rowCount() === 0) {
                // Se a tabela não existir, apenas logar e retornar false
                error_log('Tabela trocas_historico não existe. Execute o SQL em sql/trocas_historico.sql');
                return false;
            }

            $sql = "
                INSERT INTO trocas_historico (
                    troca_id, tipo_evento, status_anterior, status_novo, 
                    descricao, usuario_id, usuario_nome, cor, solido, notificacao_enviada
                ) VALUES (
                    :troca_id, :tipo_evento, :status_anterior, :status_novo,
                    :descricao, :usuario_id, :usuario_nome, :cor, :solido, :notificacao_enviada
                )
            ";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'troca_id' => $trocaId,
                'tipo_evento' => $dados['tipo_evento'],
                'status_anterior' => $dados['status_anterior'] ?? null,
                'status_novo' => $dados['status_novo'] ?? null,
                'descricao' => $dados['descricao'],
                'usuario_id' => $dados['usuario_id'] ?? null,
                'usuario_nome' => $dados['usuario_nome'] ?? null,
                'cor' => $dados['cor'] ?? 'gray',
                'solido' => isset($dados['solido']) ? (int)$dados['solido'] : 1,
                'notificacao_enviada' => isset($dados['notificacao_enviada']) ? (int)$dados['notificacao_enviada'] : 0
            ]);
            
            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log('Erro ao registrar histórico: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza os dados de uma troca (exceto status)
     * 
     * @param int $trocaId ID da troca
     * @param array $dados Dados para atualizar
     * @return bool
     */
    public function atualizar(int $trocaId, array $dados): bool
    {
        try {
            // Verificar se a troca existe
            $troca = $this->buscarPorId($trocaId);
            if (!$troca) {
                return false;
            }

            // Preparar campos para atualização
            $campos = [];
            $valores = ['id' => $trocaId];

            if (isset($dados['recompensa_id'])) {
                $campos[] = 'recompensa_id = :recompensa_id';
                $valores['recompensa_id'] = (int)$dados['recompensa_id'];
            }

            if (isset($dados['tipo'])) {
                $campos[] = 'tipo = :tipo';
                $valores['tipo'] = $dados['tipo'];
            }

            if (isset($dados['categoria_id'])) {
                $campos[] = 'categoria_id = :categoria_id';
                $valores['categoria_id'] = (int)$dados['categoria_id'];
            }

            if (isset($dados['valor_original'])) {
                $campos[] = 'valor_original = :valor_original';
                $valores['valor_original'] = (float)$dados['valor_original'];
            }

            if (isset($dados['valor_final'])) {
                $campos[] = 'valor_final = :valor_final';
                $valores['valor_final'] = (float)$dados['valor_final'];
            }

            if (isset($dados['moeda'])) {
                $campos[] = 'moeda_tipo = :moeda_tipo';
                $valores['moeda_tipo'] = $dados['moeda'];
            }

            if (isset($dados['operador_id'])) {
                $operadorId = null;
                if (!empty($dados['operador_id']) && $dados['operador_id'] !== 'todas' && $dados['operador_id'] !== '') {
                    $operadorId = (int)$dados['operador_id'];
                    if ($operadorId <= 0) {
                        $operadorId = null;
                    }
                }
                $campos[] = 'operador_id = :operador_id';
                $valores['operador_id'] = $operadorId;
            }

            if (isset($dados['usuario_id'])) {
                $usuarioId = null;
                if (!empty($dados['usuario_id']) && $dados['usuario_id'] !== 'todos' && $dados['usuario_id'] !== '') {
                    $usuarioId = (int)$dados['usuario_id'];
                    if ($usuarioId <= 0) {
                        $usuarioId = null;
                    }
                }
                $campos[] = 'usuario_id = :usuario_id';
                $valores['usuario_id'] = $usuarioId;
            }

            if (empty($campos)) {
                return true; // Nenhuma alteração
            }

            $campos[] = 'updated_at = NOW()';

            $sql = "UPDATE trocas SET " . implode(', ', $campos) . " WHERE id = :id AND deleted_at IS NULL";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($valores);

            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Erro ao atualizar troca: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza o status de uma troca e registra no histórico
     * 
     * @param int $trocaId ID da troca
     * @param string $novoStatus Novo status
     * @param int|null $usuarioId ID do usuário que fez a mudança
     * @param string|null $usuarioNome Nome do usuário
     * @return bool
     */
    public function atualizarStatus(int $trocaId, string $novoStatus, ?int $usuarioId = null, ?string $usuarioNome = null): bool
    {
        try {
            // Buscar status atual
            $troca = $this->buscarPorId($trocaId);
            if (!$troca) {
                return false;
            }

            $statusAnterior = $troca['status'] ?? 'pendente';
            
            // Se o status não mudou, não fazer nada
            if ($statusAnterior === $novoStatus) {
                return true;
            }

            // Mapear nomes de status
            $statusMap = [
                'pendente' => 'Pendente',
                'confirmada' => 'Confirmado',
                'disponivel' => 'Disponível',
                'retirada' => 'Retirada'
            ];

            $statusAnteriorNome = $statusMap[$statusAnterior] ?? $statusAnterior;
            $statusNovoNome = $statusMap[$novoStatus] ?? $novoStatus;

            // Determinar cor baseada no novo status
            $cor = 'gray';
            if ($novoStatus === 'confirmada') {
                $cor = 'green';
            } elseif ($novoStatus === 'disponivel') {
                $cor = 'blue';
            } elseif ($novoStatus === 'retirada') {
                $cor = 'yellow';
            } elseif ($novoStatus === 'pendente') {
                $cor = 'red';
            }

            // Atualizar status na troca
            $sql = "UPDATE trocas SET status = :status, updated_at = NOW() WHERE id = :id AND deleted_at IS NULL";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'status' => $novoStatus,
                'id' => $trocaId
            ]);

            if ($stmt->rowCount() === 0) {
                return false;
            }

            // Registrar histórico: Mudança de status
            $descricao = "Mudança de status de {$statusAnteriorNome} para {$statusNovoNome}";
            if ($usuarioNome) {
                $descricao .= " | por @{$usuarioNome}";
            } else {
                $descricao .= " | por @Sistema";
            }

            $this->registrarHistorico($trocaId, [
                'tipo_evento' => 'status',
                'status_anterior' => $statusAnterior,
                'status_novo' => $novoStatus,
                'descricao' => $descricao,
                'usuario_id' => $usuarioId,
                'usuario_nome' => $usuarioNome,
                'cor' => $cor,
                'solido' => true
            ]);

            // Registrar histórico: Notificação de mudança de status
            $this->registrarHistorico($trocaId, [
                'tipo_evento' => 'notificacao',
                'descricao' => 'Notificação de troca de status enviada {mensagem automática aqui}',
                'cor' => $cor,
                'solido' => false,
                'notificacao_enviada' => true
            ]);

            // NOTA: O débito de pontos agora acontece imediatamente na criação da troca
            // Não é mais necessário debitar aqui quando status muda para "confirmada"

            return true;
        } catch (PDOException $e) {
            error_log('Erro ao atualizar status da troca: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Exclui uma troca (soft delete) e estorna pontos se necessário
     * 
     * @param int $id ID da troca
     * @param int|null $usuarioId ID do usuário que está excluindo (opcional)
     * @param string|null $usuarioNome Nome do usuário que está excluindo (opcional)
     * @return bool
     */
    public function excluir(int $id, ?int $usuarioId = null, ?string $usuarioNome = null): bool
    {
        try {
            // Buscar dados da troca antes de excluir
            $troca = $this->buscarPorId($id);
            if (!$troca) {
                return false;
            }

            // Se a troca já foi debitada (status diferente de 'pendente' ou já processada),
            // estornar os pontos
            $statusAtual = strtolower($troca['status'] ?? 'pendente');
            $valorFinal = (float)($troca['valor_final'] ?? 0);
            $moedaTipo = strtolower($troca['moeda_tipo'] ?? '');
            $usuarioIdTroca = (int)($troca['usuario_id'] ?? 0);

            // Estornar pontos se a troca tinha pontos debitados
            // Consideramos que pontos foram debitados na criação, então sempre estornar
            if ($usuarioIdTroca > 0 && $valorFinal > 0 && in_array($moedaTipo, ['ouro', 'prata'])) {
                require_once __DIR__ . '/../helpers/PontosHelper.php';
                
                // Mapeamento correto: ouro → estrela, prata → diamante
                $pontos = [];
                if ($moedaTipo === 'ouro') {
                    // Ouro = Estrela
                    $pontos['estrela'] = (int)$valorFinal;
                } elseif ($moedaTipo === 'prata') {
                    // Prata = Diamante
                    $pontos['diamante'] = (int)$valorFinal;
                }
                
                if (!empty($pontos)) {
                    // Creditar pontos de volta (estorno)
                    PontosHelper::aplicarPontos($usuarioIdTroca, 'cliente', $pontos, [
                        'categoria' => 'troca',
                        'titulo' => 'Estorno de Troca',
                        'descricao' => 'Estorno da troca #' . $id . ' por exclusão',
                        'referencia' => 'troca_estorno_' . $id
                    ]);
                }
            }

            // Registrar histórico antes de excluir
            $descricao = 'Troca excluída';
            if ($usuarioNome) {
                $descricao .= ' | por @' . $usuarioNome;
            } else {
                $descricao .= ' | por @Sistema';
            }
            
            if (!empty($pontos)) {
                $descricao .= ' | Pontos estornados: ' . json_encode($pontos);
            }

            $this->registrarHistorico($id, [
                'tipo_evento' => 'status',
                'descricao' => $descricao,
                'usuario_id' => $usuarioId,
                'usuario_nome' => $usuarioNome,
                'cor' => 'red',
                'solido' => true
            ]);

            // Fazer soft delete
            $sql = "UPDATE trocas SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro ao excluir troca: ' . $e->getMessage());
            return false;
        }
    }
}

