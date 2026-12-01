<?php
/**
 * Controller de Trocas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/Troca.php';
require_once __DIR__ . '/../config/database.php';

class TrocaController extends BaseController
{
    /**
     * Exibe a página de trocas
     */
    public function index($request, $response, $args)
    {
        $trocaModel = new Troca();
        
        // Obter parâmetros de filtro e paginação
        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 15);
        
        $filtros = [
            'recompensa_id' => $queryParams['recompensa_id'] ?? '',
            'tipo' => $queryParams['tipo'] ?? '',
            'categoria_id' => $queryParams['categoria_id'] ?? '',
            'status' => $queryParams['status'] ?? ''
        ];
        
        // Remover filtros vazios
        $filtros = array_filter($filtros, function($value) {
            return $value !== '';
        });
        
        // Filtrar por operadora se for Admin Operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            error_log('TrocaController::index() - Admin Operador - operadores_ids da sessão: ' . json_encode($operadoresIds));
            
            // Garantir que é um array e converter para inteiros
            if (is_array($operadoresIds) && !empty($operadoresIds)) {
                $operadoresIds = array_map('intval', array_filter($operadoresIds, 'is_numeric'));
                if (!empty($operadoresIds)) {
                    $filtros['operadores_ids'] = $operadoresIds;
                    error_log('TrocaController::index() - Filtro aplicado com operadores_ids: ' . json_encode($operadoresIds));
                } else {
                    // Se não há operadores válidos, forçar array vazio para não retornar nada
                    $filtros['operadores_ids'] = [];
                    error_log('TrocaController::index() - operadores_ids vazio após filtro, forçando array vazio');
                }
            } else {
                // Se não há operadores_ids na sessão, forçar array vazio para não retornar nada
                $filtros['operadores_ids'] = [];
                error_log('TrocaController::index() - operadores_ids não é array válido ou está vazio, forçando array vazio');
            }
        }
        
        $resultado = $trocaModel->listar($filtros, $pagina, $porPagina);
        
        // Buscar dados para filtros
        $recompensas = $trocaModel->buscarRecompensas();
        $categorias = $trocaModel->buscarCategorias();
        
        // Buscar operadores configurados (os 4 operadores principais)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        return $this->render($response, 'troca.twig', [
            'title' => 'Trocas - Carris',
            'trocas' => $resultado['dados'],
            'recompensas' => $recompensas,
            'categorias' => $categorias,
            'operadores_configurados' => $operadoresConfigurados,
            'paginacao' => [
                'total' => $resultado['total'],
                'pagina' => $resultado['pagina'],
                'total_paginas' => $resultado['total_paginas'],
                'por_pagina' => $resultado['por_pagina']
            ],
            'filtros' => $filtros
        ]);
    }

    /**
     * Exibe a página de detalhes da troca
     */
    public function detail($request, $response, $args)
    {
        $trocaModel = new Troca();
        $id = (int)($args['id'] ?? 0);

        if ($id <= 0) {
            // Redirecionar para lista se ID inválido
            return $response->withRedirect('/troca');
        }

        // Buscar dados da troca
        $troca = $trocaModel->buscarPorId($id);

        if ($troca === false) {
            // Redirecionar para lista se troca não encontrada
            return $response->withRedirect('/troca');
        }

        // Validação: OPERADOR ADMIN só pode ver trocas dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            
            // Verificar se a troca pertence a um dos operadores do admin
            $trocaOperadorId = $troca['operador_id'] ?? null;
            $temPermissao = false;
            
            if ($trocaOperadorId && in_array((int)$trocaOperadorId, $operadoresIds)) {
                $temPermissao = true;
            } else {
                // Se a troca não tem operador_id, verificar pelo operador_id do usuário
                if (empty($trocaOperadorId) && !empty($troca['usuario_id'])) {
                    $pdo = getDatabase();
                    try {
                        $sqlUsuario = "SELECT operador_id FROM aplicacao WHERE id = :id AND excluido_em IS NULL";
                        $stmtUsuario = $pdo->prepare($sqlUsuario);
                        $stmtUsuario->execute(['id' => $troca['usuario_id']]);
                        $usuario = $stmtUsuario->fetch(PDO::FETCH_ASSOC);
                        
                        if ($usuario && !empty($usuario['operador_id']) && in_array((int)$usuario['operador_id'], $operadoresIds)) {
                            $temPermissao = true;
                        }
                    } catch (PDOException $e) {
                        error_log('Erro ao verificar permissão de troca: ' . $e->getMessage());
                    }
                }
            }
            
            if (!$temPermissao) {
                // Redirecionar para listagem se não tiver permissão
                return $response->withRedirect('/troca');
            }
        }

        // Buscar histórico de eventos da troca
        $historico = $trocaModel->buscarHistorico($id);

        // Buscar informações adicionais do usuário se houver
        $usuarioInfo = null;
        if (!empty($troca['usuario_id'])) {
            $pdo = getDatabase();
            try {
                $sqlUsuario = "
                    SELECT a.id, a.nome, a.apelido, a.email, a.operador_id, o.nome as operador_nome
                    FROM aplicacao a
                    LEFT JOIN operadores o ON a.operador_id = o.id
                    WHERE a.id = :id AND a.excluido_em IS NULL
                ";
                $stmtUsuario = $pdo->prepare($sqlUsuario);
                $stmtUsuario->execute(['id' => $troca['usuario_id']]);
                $usuarioInfo = $stmtUsuario->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                error_log('Erro ao buscar informações do usuário: ' . $e->getMessage());
            }
        }

        return $this->render($response, 'troca_detail.twig', [
            'title' => 'Detalhes da Troca - Carris',
            'troca' => $troca,
            'historico' => $historico,
            'usuario_info' => $usuarioInfo
        ]);
    }

    /**
     * Cria uma nova troca (POST)
     */
    public function store($request, $response, $args)
    {
        try {
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            $trocaModel = new Troca();
            
            // Obter dados do request
            $dados = [];
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $dados = $request->getParsedBody();
            } else {
                $body = (string)$request->getBody();
                $json = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                    $dados = $json;
                }
            }

            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Validação: OPERADOR ADMIN só pode criar trocas para seus próprios operadores
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Verificar operador_id (seleção única agora)
                // Processar antes da validação para ter o valor correto
                $operadorIdParaValidar = null;
                if (isset($dados['operador_id']) && !empty($dados['operador_id']) && $dados['operador_id'] !== 'todas') {
                    $operadorIdParaValidar = (int)$dados['operador_id'];
                }
                
                // Validar operador se foi fornecido
                if ($operadorIdParaValidar && !in_array($operadorIdParaValidar, $operadoresIds)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode criar trocas para seus próprios operadores'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Verificar usuario_id se foi fornecido
                if (!empty($dados['usuario_id']) && $dados['usuario_id'] !== 'todos') {
                    $usuarioId = (int)$dados['usuario_id'];
                    
                    // Buscar o operador_id do usuário
                    $pdo = getDatabase();
                    $sqlUsuario = "
                        SELECT operador_id
                        FROM aplicacao
                        WHERE id = :id AND excluido_em IS NULL
                    ";
                    $stmtUsuario = $pdo->prepare($sqlUsuario);
                    $stmtUsuario->execute(['id' => $usuarioId]);
                    $usuario = $stmtUsuario->fetch(PDO::FETCH_ASSOC);
                    
                    if ($usuario && !empty($usuario['operador_id'])) {
                        $usuarioOperadorId = (int)$usuario['operador_id'];
                        if (!in_array($usuarioOperadorId, $operadoresIds)) {
                            $response->getBody()->write(json_encode([
                                'success' => false,
                                'message' => 'Você só pode criar trocas para usuários dos seus próprios operadores'
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                        }
                    }
                }
            }

            // Processar operador_id (seleção única)
            // O template agora envia 'operador_id' diretamente (não mais 'operadores')
            if (isset($dados['operador_id'])) {
                if ($dados['operador_id'] === 'todas' || $dados['operador_id'] === '' || $dados['operador_id'] === null) {
                    $dados['operador_id'] = null;
                } else {
                    $dados['operador_id'] = (int)$dados['operador_id'];
                    if ($dados['operador_id'] <= 0) {
                        $dados['operador_id'] = null;
                    }
                }
            } else {
                // Se não veio, deixar null
                $dados['operador_id'] = null;
            }
            
            // Processar usuario_id
            // Se for 'todos' ou vazio, deixar null
            if (isset($dados['usuario_id'])) {
                if ($dados['usuario_id'] === 'todos' || $dados['usuario_id'] === '' || $dados['usuario_id'] === null) {
                    $dados['usuario_id'] = null;
                } else {
                    // Garantir que é um inteiro válido
                    $dados['usuario_id'] = (int)$dados['usuario_id'];
                    if ($dados['usuario_id'] <= 0) {
                        $dados['usuario_id'] = null;
                    }
                }
            } else {
                $dados['usuario_id'] = null;
            }
            
            // Log para debug (remover em produção)
            error_log('TrocaController::store() - Dados processados: operador_id=' . ($dados['operador_id'] ?? 'null') . ', usuario_id=' . ($dados['usuario_id'] ?? 'null'));

            // Criar a troca
            $troca = $trocaModel->criar($dados);

            if ($troca === false) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao criar troca. Verifique os dados fornecidos.'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Motor multi-canal: troca criada pelo dashboard como presente automatico
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                if (!empty($dados['usuario_id']) && !empty($troca['id'])) {
                    NotificacaoHelper::publicarEvento('troca.presente_automatico', [
                        'entidade_tipo' => 'troca',
                        'entidade_id' => (int)$troca['id'],
                        'recompensa_nome' => $troca['recompensa_nome'] ?? '',
                        'dedup_key' => 'troca_presente:' . (int)$troca['id'],
                        'cta_url' => '/troca/' . (int)$troca['id'],
                    ], [(int)$dados['usuario_id']]);
                }
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper troca.presente_automatico: ' . $e->getMessage());
            }

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Troca criada com sucesso!',
                'data' => $troca
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao criar troca: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro interno do servidor: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca uma troca por ID (GET)
     */
    public function show($request, $response, $args)
    {
        try {
            $trocaModel = new Troca();
            $id = (int)($args['id'] ?? 0);

            if ($id <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $troca = $trocaModel->buscarPorId($id);

            if ($troca === false) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Troca não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $troca
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao buscar troca: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro interno do servidor'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma troca (POST/PUT)
     */
    public function update($request, $response, $args)
    {
        try {
            $trocaModel = new Troca();
            $id = (int)($args['id'] ?? 0);

            if ($id <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Obter dados do request
            $dados = [];
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $dados = $request->getParsedBody();
            } else {
                $body = (string)$request->getBody();
                $json = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                    $dados = $json;
                }
            }

            // Verificar se a troca existe
            $troca = $trocaModel->buscarPorId($id);
            if ($troca === false) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Troca não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Validação: OPERADOR ADMIN só pode editar trocas para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Verificar se a troca pertence a um dos operadores do admin
                $trocaOperadorId = $troca['operador_id'] ?? null;
                if ($trocaOperadorId) {
                    if (!in_array((int)$trocaOperadorId, $operadoresIds)) {
                        // Se não tem operador_id na troca, verificar pelo usuario_id
                        if (!empty($troca['usuario_id'])) {
                            $pdo = getDatabase();
                            $sqlUsuario = "SELECT operador_id FROM aplicacao WHERE id = :id AND excluido_em IS NULL";
                            $stmtUsuario = $pdo->prepare($sqlUsuario);
                            $stmtUsuario->execute(['id' => (int)$troca['usuario_id']]);
                            $usuario = $stmtUsuario->fetch(PDO::FETCH_ASSOC);
                            
                            if ($usuario && !empty($usuario['operador_id'])) {
                                $usuarioOperadorId = (int)$usuario['operador_id'];
                                if (!in_array($usuarioOperadorId, $operadoresIds)) {
                                    $response->getBody()->write(json_encode([
                                        'success' => false,
                                        'message' => 'Você não tem permissão para editar esta troca'
                                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                                }
                            } else {
                                $response->getBody()->write(json_encode([
                                    'success' => false,
                                    'message' => 'Você não tem permissão para editar esta troca'
                                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                            }
                        } else {
                            $response->getBody()->write(json_encode([
                                'success' => false,
                                'message' => 'Você não tem permissão para editar esta troca'
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                        }
                    }
                } elseif (!empty($troca['usuario_id'])) {
                    // Se não tem operador_id na troca, verificar pelo usuario_id
                    $pdo = getDatabase();
                    $sqlUsuario = "SELECT operador_id FROM aplicacao WHERE id = :id AND excluido_em IS NULL";
                    $stmtUsuario = $pdo->prepare($sqlUsuario);
                    $stmtUsuario->execute(['id' => (int)$troca['usuario_id']]);
                    $usuario = $stmtUsuario->fetch(PDO::FETCH_ASSOC);
                    
                    if ($usuario && !empty($usuario['operador_id'])) {
                        $usuarioOperadorId = (int)$usuario['operador_id'];
                        if (!in_array($usuarioOperadorId, $operadoresIds)) {
                            $response->getBody()->write(json_encode([
                                'success' => false,
                                'message' => 'Você não tem permissão para editar esta troca'
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                        }
                    }
                }
                
                // Validar novos valores se estiver alterando operador_id ou usuario_id
                if (isset($dados['operador_id']) && !empty($dados['operador_id']) && $dados['operador_id'] !== 'todas') {
                    $novoOperadorId = (int)$dados['operador_id'];
                    if (!in_array($novoOperadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode editar trocas para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
                
                if (isset($dados['usuario_id']) && !empty($dados['usuario_id']) && $dados['usuario_id'] !== 'todos') {
                    $novoUsuarioId = (int)$dados['usuario_id'];
                    $pdo = getDatabase();
                    $sqlUsuario = "SELECT operador_id FROM aplicacao WHERE id = :id AND excluido_em IS NULL";
                    $stmtUsuario = $pdo->prepare($sqlUsuario);
                    $stmtUsuario->execute(['id' => $novoUsuarioId]);
                    $usuario = $stmtUsuario->fetch(PDO::FETCH_ASSOC);
                    
                    if ($usuario && !empty($usuario['operador_id'])) {
                        $usuarioOperadorId = (int)$usuario['operador_id'];
                        if (!in_array($usuarioOperadorId, $operadoresIds)) {
                            $response->getBody()->write(json_encode([
                                'success' => false,
                                'message' => 'Você só pode editar trocas para usuários dos seus próprios operadores'
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                        }
                    }
                }
            }

            // Se status foi alterado, usar método específico que registra histórico
            if (isset($dados['status']) && $dados['status'] !== $troca['status']) {
                $usuarioId = $_SESSION['usuario_id'] ?? null;
                $usuarioNome = $_SESSION['usuario_nome'] ?? null;
                
                $sucesso = $trocaModel->atualizarStatus($id, $dados['status'], $usuarioId, $usuarioNome);
                
                if ($sucesso) {
                    // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
                    try {
                        require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                        $statusNovo = strtolower((string)$dados['status']);
                        $mapaEvento = [
                            'confirmada' => 'troca.status_confirmado',
                            'confirmado' => 'troca.status_confirmado',
                            'disponivel' => 'troca.status_disponivel',
                            'retirada' => 'troca.status_retirada',
                        ];
                        if (isset($mapaEvento[$statusNovo]) && !empty($troca['usuario_id'])) {
                            NotificacaoHelper::publicarEvento($mapaEvento[$statusNovo], [
                                'entidade_tipo' => 'troca',
                                'entidade_id' => (int)$id,
                                'recompensa_nome' => $troca['recompensa_nome'] ?? '',
                                'prazo_retirada' => $troca['data_limite_retirada'] ?? ($troca['prazo_retirada'] ?? ''),
                                'instrucoes_retirada' => $troca['instrucoes_retirada'] ?? '',
                                'dedup_key' => 'troca_status:' . (int)$id . ':' . $statusNovo,
                                'cta_url' => '/troca/' . (int)$id,
                            ], [(int)$troca['usuario_id']]);
                        }
                    } catch (\Throwable $e) {
                        error_log('NotificacaoHelper troca.status_*: ' . $e->getMessage());
                    }

                    $response->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Status atualizado com sucesso'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
                } else {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao atualizar status'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }

            // Remover status dos dados se estiver presente (status é gerenciado separadamente)
            unset($dados['status']);

            // Processar operador_id (seleção única)
            // O template agora envia 'operador_id' diretamente (não mais 'operadores')
            if (isset($dados['operador_id'])) {
                if ($dados['operador_id'] === 'todas' || $dados['operador_id'] === '' || $dados['operador_id'] === null) {
                    $dados['operador_id'] = null;
                } else {
                    $dados['operador_id'] = (int)$dados['operador_id'];
                    if ($dados['operador_id'] <= 0) {
                        $dados['operador_id'] = null;
                    }
                }
            }
            // Se não veio operador_id, não alterar (manter o valor atual da troca)
            
            // Processar usuario_id
            // Se for 'todos' ou vazio, deixar null
            if (isset($dados['usuario_id'])) {
                if ($dados['usuario_id'] === 'todos' || $dados['usuario_id'] === '' || $dados['usuario_id'] === null) {
                    $dados['usuario_id'] = null;
                } else {
                    // Garantir que é um inteiro válido
                    $dados['usuario_id'] = (int)$dados['usuario_id'];
                    if ($dados['usuario_id'] <= 0) {
                        $dados['usuario_id'] = null;
                    }
                }
            }
            // Se não veio usuario_id, não alterar (manter o valor atual da troca)
            
            // Log para debug (remover em produção)
            error_log('TrocaController::update() - Dados processados: operador_id=' . (isset($dados['operador_id']) ? ($dados['operador_id'] ?? 'null') : 'não alterado') . ', usuario_id=' . (isset($dados['usuario_id']) ? ($dados['usuario_id'] ?? 'null') : 'não alterado'));

            // Atualizar outros campos da troca
            $sucesso = $trocaModel->atualizar($id, $dados);
            
            if ($sucesso) {
            $response->getBody()->write(json_encode([
                'success' => true,
                    'message' => 'Troca atualizada com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            } else {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar troca'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

        } catch (Exception $e) {
            error_log('Erro ao atualizar troca: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro interno do servidor'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Deleta uma troca (DELETE)
     */
    public function delete($request, $response, $args)
    {
        try {
            $trocaModel = new Troca();
            $id = (int)($args['id'] ?? 0);

            if ($id <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Verificar se a troca existe
            $troca = $trocaModel->buscarPorId($id);
            if ($troca === false) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Troca não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Excluir a troca (soft delete) com estorno de pontos
            $usuarioId = $_SESSION['usuario_id'] ?? null;
            $usuarioNome = $_SESSION['usuario_nome'] ?? null;
            $sucesso = $trocaModel->excluir($id, $usuarioId, $usuarioNome);

            if ($sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Troca excluída com sucesso'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            } else {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir troca'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

        } catch (Exception $e) {
            error_log('Erro ao deletar troca: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro interno do servidor'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Histórico de trocas dos Colaboradores
     * GET /dashboard/api/colaboradores/trocas
     */
    public function historicoTrocasColaboradores($request, $response, $args)
    {
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (!PermissionMiddleware::isOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 20);
        $offset = ($pagina - 1) * $porPagina;
        
        $pdo = getDatabase();
        
        try {
            // Se for super admin, buscar todas as trocas de colaboradores
            if (PermissionMiddleware::isSuperAdmin()) {
                $sql = "SELECT 
                            t.id,
                            t.status,
                            t.valor_original,
                            t.valor_final,
                            t.moeda_tipo,
                            t.data,
                            t.expira_em,
                            CONCAT(a.nome, ' ', a.apelido) AS colaborador_nome,
                            a.email AS colaborador_email,
                            r.nome AS recompensa_nome,
                            r.imagem AS recompensa_imagem,
                            o.nome AS operador_nome
                        FROM trocas t
                        INNER JOIN aplicacao a ON t.usuario_id = a.id
                        INNER JOIN permissoes p ON a.permissao_id = p.id
                        INNER JOIN recompensas r ON t.recompensa_id = r.id
                        LEFT JOIN operadores o ON a.operador_id = o.id
                        WHERE p.slug = 'colaborador'
                            AND a.excluido_em IS NULL
                        ORDER BY t.data DESC, t.id DESC
                        LIMIT :limit OFFSET :offset";
                
                $sqlCount = "SELECT COUNT(*) as total
                             FROM trocas t
                             INNER JOIN aplicacao a ON t.usuario_id = a.id
                             INNER JOIN permissoes p ON a.permissao_id = p.id
                             WHERE p.slug = 'colaborador'
                                 AND a.excluido_em IS NULL";
                
                $stmt = $pdo->prepare($sql);
                $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
                $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
                $stmt->execute();
                
                $total = (int)$pdo->query($sqlCount)->fetch(PDO::FETCH_ASSOC)['total'];
            } else {
                // Se for operador, buscar apenas trocas dos colaboradores da sua operadora
                if (empty($operadoresIds)) {
                    $response->getBody()->write(json_encode([
                        'success' => true,
                        'data' => [
                            'trocas' => [],
                            'paginacao' => [
                                'total' => 0,
                                'pagina' => $pagina,
                                'total_paginas' => 0,
                                'por_pagina' => $porPagina
                            ]
                        ]
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                $placeholders = implode(',', array_fill(0, count($operadoresIds), '?'));
                $sql = "SELECT 
                            t.id,
                            t.status,
                            t.valor_original,
                            t.valor_final,
                            t.moeda_tipo,
                            t.data,
                            t.expira_em,
                            CONCAT(a.nome, ' ', a.apelido) AS colaborador_nome,
                            a.email AS colaborador_email,
                            r.nome AS recompensa_nome,
                            r.imagem AS recompensa_imagem,
                            o.nome AS operador_nome
                        FROM trocas t
                        INNER JOIN aplicacao a ON t.usuario_id = a.id
                        INNER JOIN permissoes p ON a.permissao_id = p.id
                        INNER JOIN recompensas r ON t.recompensa_id = r.id
                        LEFT JOIN operadores o ON a.operador_id = o.id
                        WHERE a.operador_id IN ($placeholders)
                            AND p.slug = 'colaborador'
                            AND a.excluido_em IS NULL
                        ORDER BY t.data DESC, t.id DESC
                        LIMIT ? OFFSET ?";
                
                $sqlCount = "SELECT COUNT(*) as total
                             FROM trocas t
                             INNER JOIN aplicacao a ON t.usuario_id = a.id
                             INNER JOIN permissoes p ON a.permissao_id = p.id
                             WHERE a.operador_id IN ($placeholders)
                                 AND p.slug = 'colaborador'
                                 AND a.excluido_em IS NULL";
                
                $params = array_merge(
                    array_map('intval', $operadoresIds),
                    [$porPagina, $offset]
                );
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                
                $countParams = array_map('intval', $operadoresIds);
                $stmtCount = $pdo->prepare($sqlCount);
                $stmtCount->execute($countParams);
                $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];
            }
            
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'data' => [
                        'trocas' => $trocas,
                        'paginacao' => [
                            'total' => $total,
                            'pagina' => $pagina,
                            'total_paginas' => ceil($total / $porPagina),
                            'por_pagina' => $porPagina
                        ]
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
        } catch (Exception $e) {
            error_log('Erro ao buscar histórico de trocas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar histórico de trocas: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Cria uma troca via API externa (com autenticação)
     * POST /api/troca
     * 
     * Recebe: recompensa_id, valor, moeda
     * Valida saldo do usuário antes de criar
     */
    public function criarViaApi($request, $response, $args)
    {
        try {
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            if (!$usuarioId || $usuarioTipo !== 'cliente') {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Acesso negado. Apenas clientes podem criar trocas.'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Obter dados do request
            $body = (string)$request->getBody();
            $dados = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($dados)) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Dados inválidos. JSON esperado.'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar campos obrigatórios
            if (empty($dados['recompensa_id'])) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'recompensa_id é obrigatório'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (empty($dados['valor']) || $dados['valor'] <= 0) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'valor deve ser maior que zero'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (empty($dados['moeda'])) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'moeda é obrigatória'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar recompensa
            require_once __DIR__ . '/../models/Recompensa.php';
            $recompensaModel = new Recompensa();
            $recompensa = $recompensaModel->buscarPorId((int)$dados['recompensa_id']);
            
            if (!$recompensa) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Recompensa não encontrada'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar usuário para obter operador_id e validar saldo
            require_once __DIR__ . '/../models/Cliente.php';
            $clienteModel = new Cliente();
            $usuario = $clienteModel->buscarPorId($usuarioId);
            
            if (!$usuario) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Usuário não encontrado'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar saldo do usuário
            // Mapeamento correto: ouro → estrela, prata → diamante
            $moedaRecebida = strtolower(trim($dados['moeda']));
            $valorNecessario = (float)$dados['valor'];
            $saldoDisponivel = 0;
            $moedaNome = '';
            
            if ($moedaRecebida === 'ouro') {
                // Ouro = Estrela
                $saldoDisponivel = (int)($usuario['ouro'] ?? 0); // Cliente retorna 'ouro' que é mapeado de estrela
                $moedaNome = 'estrela';
            } elseif ($moedaRecebida === 'prata') {
                // Prata = Diamante
                $saldoDisponivel = (int)($usuario['diamante'] ?? 0);
                $moedaNome = 'diamante';
            } else {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Moeda inválida. Use "ouro" ou "prata"'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if ($saldoDisponivel < $valorNecessario) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Saldo insuficiente. Você possui ' . $saldoDisponivel . ' ' . $moedaNome . '(s), mas precisa de ' . $valorNecessario
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Preparar dados para criação da troca
            $dadosTroca = array(
                'recompensa_id' => (int)$dados['recompensa_id'],
                'tipo' => $recompensa['tipo'] ?? 'produto',
                'categoria_id' => (int)($recompensa['categoria_id'] ?? 0),
                'valor_original' => $valorNecessario,
                'valor_final' => $valorNecessario,
                'moeda' => $moedaRecebida, // 'ouro' ou 'prata'
                'usuario_id' => $usuarioId,
                'operador_id' => $usuario['operador_id'] ?? null,
                'status' => 'pendente'
            );
            
            // Criar a troca
            $trocaModel = new Troca();
            $troca = $trocaModel->criar($dadosTroca);
            
            if ($troca === false) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Erro ao criar troca. Tente novamente.'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $trocaId = $troca['id'] ?? null;
            
            // Debitar pontos imediatamente após criar a troca
            require_once __DIR__ . '/../helpers/PontosHelper.php';
            
            // Preparar pontos para debitar (mapeamento correto: ouro → estrela, prata → diamante)
            $pontos = [];
            if ($moedaRecebida === 'ouro') {
                // Ouro = Estrela
                $pontos['estrela'] = (int)$valorNecessario;
            } elseif ($moedaRecebida === 'prata') {
                // Prata = Diamante
                $pontos['diamante'] = (int)$valorNecessario;
            }
            
            if (!empty($pontos)) {
                $debitoSucesso = PontosHelper::debitarPontos($usuarioId, 'cliente', $pontos, [
                    'categoria' => 'troca',
                    'titulo' => 'Troca Solicitada',
                    'descricao' => 'Pontos debitados pela criação da troca #' . $trocaId,
                    'referencia' => 'troca_' . $trocaId
                ]);
                
                if (!$debitoSucesso) {
                    // Log do erro, mas não revertemos a troca pois o atualizarGamificacao já usa transação
                    error_log('Erro ao debitar pontos para a troca #' . $trocaId . '. Troca criada mas débito falhou.');
                    // Continuamos mesmo assim, pois o sistema de pontos tem seu próprio controle de transação
                }
            }
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'message' => 'Troca criada com sucesso!',
                'data' => array(
                    'id' => $trocaId,
                    'recompensa_id' => $troca['recompensa_id'] ?? null,
                    'status' => $troca['status'] ?? 'pendente',
                    'valor' => $troca['valor_final'] ?? $valorNecessario,
                    'moeda' => $troca['moeda_tipo'] ?? $moedaRecebida
                )
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao criar troca via API: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro interno do servidor'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista as trocas do usuário logado via API
     * GET /api/trocas/minhas-trocas
     * 
     * Retorna todas as trocas do usuário autenticado com dados completos da recompensa
     */
    public function minhasTrocas($request, $response, $args)
    {
        try {
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            if (!$usuarioId || $usuarioTipo !== 'cliente') {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Acesso negado. Apenas clientes podem visualizar suas trocas.'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            require_once __DIR__ . '/../config/database.php';
            require_once __DIR__ . '/../helpers/UrlHelper.php';
            
            $pdo = getDatabase();
            
            // Buscar trocas do usuário com dados completos da recompensa
            $sql = "
                SELECT 
                    t.id,
                    t.recompensa_id,
                    t.status,
                    t.valor_final as valor,
                    t.moeda_tipo as moeda,
                    COALESCE(t.created_at, t.data) as data_criacao,
                    r.nome as recompensa_nome,
                    r.tipo as recompensa_tipo,
                    r.descricao,
                    r.instrucoes,
                    r.imagem_caminho,
                    cat.nome as categoria_nome
                FROM trocas t
                INNER JOIN recompensas r ON t.recompensa_id = r.id
                LEFT JOIN categorias_recompensas cat ON r.categoria_id = cat.id
                WHERE t.usuario_id = :usuario_id 
                    AND t.deleted_at IS NULL
                ORDER BY t.data DESC, t.id DESC
            ";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['usuario_id' => $usuarioId]);
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Formatar dados
            $trocasFormatadas = array();
            
            foreach ($trocas as $troca) {
                // Formatar data
                $dataCriacao = null;
                $dataCriacaoFormatada = null;
                
                if (!empty($troca['data_criacao'])) {
                    try {
                        $dataObj = new DateTime($troca['data_criacao']);
                        $dataCriacao = $dataObj->format('Y-m-d\TH:i:s\Z');
                        
                        // Formato português: "8/nov/2024"
                        $mesesPt = array(
                            1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr',
                            5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago',
                            9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez'
                        );
                        $mes = (int)$dataObj->format('n');
                        $dataCriacaoFormatada = $dataObj->format('j') . '/' . $mesesPt[$mes] . '/' . $dataObj->format('Y');
                    } catch (Exception $e) {
                        error_log('Erro ao formatar data: ' . $e->getMessage());
                    }
                }
                
                // Mapear status (os status do banco são: pendente, confirmada, disponivel, retirada)
                // Não existe "processando" no banco, então vou manter os status existentes
                $status = strtolower($troca['status'] ?? 'pendente');
                
                // Gerar imagem_url
                $imagemUrl = null;
                if (!empty($troca['imagem_caminho'])) {
                    $imagemUrl = UrlHelper::construirUrlCompleta($request, $troca['imagem_caminho']);
                }
                
                // Mapear categoria (nome da categoria ou tipo da recompensa como fallback)
                $categoriaNome = !empty($troca['categoria_nome']) 
                    ? $troca['categoria_nome'] 
                    : ucfirst($troca['recompensa_tipo'] ?? '');
                
                // Mapear tipo da recompensa para categoria (se não tiver categoria_nome)
                if (empty($categoriaNome) && !empty($troca['recompensa_tipo'])) {
                    $tipoMap = array(
                        'produto' => 'Produtos',
                        'experiencia' => 'Experiências',
                        'servico' => 'Serviços'
                    );
                    $categoriaNome = $tipoMap[strtolower($troca['recompensa_tipo'])] ?? ucfirst($troca['recompensa_tipo']);
                }
                
                // Obter tipo da recompensa
                $tipoRecompensa = strtolower($troca['recompensa_tipo'] ?? 'produto');
                
                $trocasFormatadas[] = array(
                    'id' => (int)$troca['id'],
                    'recompensa_id' => (int)$troca['recompensa_id'],
                    'titulo' => $troca['recompensa_nome'] ?? '',
                    'tipo' => $tipoRecompensa,
                    'categoria' => $categoriaNome,
                    'status' => $status,
                    'valor' => (float)$troca['valor'],
                    'moeda' => strtolower($troca['moeda'] ?? 'ouro'),
                    'data_criacao' => $dataCriacao,
                    'data_criacao_formatada' => $dataCriacaoFormatada,
                    'descricao' => $troca['descricao'] ?? '',
                    'instrucoes' => $troca['instrucoes'] ?? '',
                    'imagem_url' => $imagemUrl,
                    'categoria_nome' => $categoriaNome
                );
            }
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => array(
                    'trocas' => $trocasFormatadas
                )
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar minhas trocas: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro interno do servidor'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca categorias por tipo (API para formulário de troca)
     * GET /dashboard/api/troca/categorias/{tipo}
     */
    public function buscarCategoriasPorTipo($request, $response, $args)
    {
        try {
            $tipo = $args['tipo'] ?? '';
            
            if (empty($tipo)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Tipo é obrigatório'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar tipo
            $tiposValidos = ['produto', 'servico', 'experiencia'];
            if (!in_array($tipo, $tiposValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Tipo inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            require_once __DIR__ . '/../models/CategoriaRecompensa.php';
            $categoriaModel = new CategoriaRecompensa();
            $categorias = $categoriaModel->listarAtivasPorTipo($tipo);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $categorias
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar categorias por tipo: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar categorias'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca recompensas por categoria (API para formulário de troca)
     * GET /dashboard/api/troca/recompensas/{categoria_id}
     */
    public function buscarRecompensasPorCategoria($request, $response, $args)
    {
        try {
            $categoriaId = (int)($args['categoria_id'] ?? 0);
            
            if ($categoriaId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID da categoria é obrigatório'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $pdo = getDatabase();
            
            $sql = "SELECT id, nome 
                    FROM recompensas 
                    WHERE categoria_id = :categoria_id 
                        AND excluido = 0 
                    ORDER BY nome ASC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['categoria_id' => $categoriaId]);
            $recompensas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $recompensas
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar recompensas por categoria: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar recompensas'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca informações da recompensa (valor_original e moeda)
     * GET /dashboard/api/troca/recompensa/{recompensa_id}/info
     */
    public function buscarInfoRecompensa($request, $response, $args)
    {
        try {
            $recompensaId = (int)($args['recompensa_id'] ?? 0);
            
            if ($recompensaId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID da recompensa é obrigatório'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $trocaModel = new Troca();
            $recompensa = $trocaModel->buscarRecompensaPorId($recompensaId);
            
            if (!$recompensa) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Recompensa não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'valor_original' => (float)($recompensa['custo_recompensa'] ?? 0),
                    'moeda' => $recompensa['moeda'] ?? 'ouro'
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar informações da recompensa: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar informações da recompensa'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca usuários por operador_id
     * GET /dashboard/api/troca/usuarios/{operador_id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function buscarUsuariosPorOperador($request, $response, $args)
    {
        try {
            $operadorId = (int)($args['operador_id'] ?? 0);
            
            if ($operadorId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID do operador é obrigatório'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $pdo = getDatabase();
            
            // Verificar se a coluna operador_id existe na tabela aplicacao
            $checkColumn = $pdo->query("SHOW COLUMNS FROM aplicacao LIKE 'operador_id'");
            $columnExists = $checkColumn->rowCount() > 0;
            
            // Verificar se a coluna apelido existe
            $checkApelido = $pdo->query("SHOW COLUMNS FROM aplicacao LIKE 'apelido'");
            $apelidoExists = $checkApelido->rowCount() > 0;
            
            if ($columnExists) {
                // Buscar usuários que pertencem ao operador (via operador_id ou campo JSON operadores)
                // Tentar múltiplas abordagens para compatibilidade
                $sqlUtilizadores = "
                    SELECT a.id, a.nome" . ($apelidoExists ? ", a.apelido" : ", '' as apelido") . ", a.operador_id, a.operadores
                    FROM aplicacao a
                    WHERE a.excluido_em IS NULL
                    AND (a.operador_id = :operador_id 
                         OR a.operadores LIKE CONCAT('%', :operador_id_str, '%'))
                    ORDER BY a.nome ASC" . ($apelidoExists ? ", a.apelido ASC" : "") . "
                ";
                $stmtUtilizadores = $pdo->prepare($sqlUtilizadores);
                $stmtUtilizadores->execute([
                    ':operador_id' => $operadorId,
                    ':operador_id_str' => (string)$operadorId
                ]);
                
                // Filtrar resultados para garantir que o ID está no array JSON (evitar matches parciais)
                $utilizadores = $stmtUtilizadores->fetchAll(PDO::FETCH_ASSOC);
                $utilizadoresFiltrados = array_filter($utilizadores, function($utilizador) use ($operadorId) {
                    // Se operador_id coincide, incluir
                    if (!empty($utilizador['operador_id']) && (int)$utilizador['operador_id'] === $operadorId) {
                        return true;
                    }
                    
                    // Se operadores é JSON, verificar se contém o ID
                    if (!empty($utilizador['operadores'])) {
                        $operadoresJson = json_decode($utilizador['operadores'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($operadoresJson)) {
                            return in_array($operadorId, array_map('intval', $operadoresJson));
                        }
                    }
                    
                    return false;
                });
                $utilizadores = array_values($utilizadoresFiltrados);
            } else {
                // Se a coluna não existir, buscar todos (sem filtro por operador)
                $sqlUtilizadores = "
                    SELECT a.id, a.nome" . ($apelidoExists ? ", a.apelido" : ", '' as apelido") . ", NULL as operador_id, NULL as operadores
                    FROM aplicacao a
                    WHERE a.excluido_em IS NULL
                    ORDER BY a.nome ASC, a.apelido ASC
                ";
                $stmtUtilizadores = $pdo->prepare($sqlUtilizadores);
                $stmtUtilizadores->execute();
                $utilizadores = $stmtUtilizadores->fetchAll(PDO::FETCH_ASSOC);
            }
            
            // Formatar dados para retorno
            $dados = array_map(function($utilizador) {
                $nomeCompleto = trim($utilizador['nome'] ?? '');
                $apelido = trim($utilizador['apelido'] ?? '');
                if ($apelido) {
                    $nomeCompleto .= ' ' . $apelido;
                }
                
                return [
                    'id' => (int)$utilizador['id'],
                    'nome' => trim($nomeCompleto),
                    'nome_simples' => trim($utilizador['nome'] ?? ''),
                    'apelido' => $apelido
                ];
            }, $utilizadores);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $dados
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar usuários por operador: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar usuários'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}

