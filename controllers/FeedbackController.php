<?php
/**
 * Controller de Feedback
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../models/Feedback.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/PontosHelper.php';
require_once __DIR__ . '/../helpers/UrlHelper.php';

class FeedbackController extends BaseController
{
    /**
     * Exibe a página de feedback
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        $feedbackModel = new Feedback();
        
        // Obter parâmetros de filtro e paginação
        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 10);
        
        $filtros = [
            'nome' => $queryParams['nome'] ?? '',
            'status' => $queryParams['status'] ?? '',
            'operador' => $queryParams['operador'] ?? '',
            'data_criacao' => $queryParams['data_criacao'] ?? ''
        ];
        
        // Remover filtros vazios
        $filtros = array_filter($filtros, function($value) {
            return $value !== '';
        });
        
        // Filtrar por operadora se for Admin Operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            if (!empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
        }
        
        $resultado = $feedbackModel->listar($filtros, $pagina, $porPagina);
        
        // Buscar operadores para Tagify
        $pdo = getDatabase();
        $sqlOperadores = "SELECT id, nome, codigo FROM operadores WHERE ativo = 1 ORDER BY nome ASC";
        $stmtOperadores = $pdo->query($sqlOperadores);
        $operadores = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
        
        // Filtrar operadores para admin-operador (só pode ver seus próprios operadores)
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadores = array_filter($operadores, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            // Reindexar array após filtro
            $operadores = array_values($operadores);
        }
        
        // Filtrar operadores_configurados também (usado no template para seleção)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        return $this->render($response, 'feedback.twig', [
            'title' => 'Feedback - Carris',
            'feedbacks' => $resultado['dados'],
            'operadores' => $operadores,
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
     * Exibe a página de detalhes do feedback
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function detail($request, $response, $args)
    {
        $id = (int)($args['id'] ?? 0);
        
        if ($id <= 0) {
            // Redirecionar para listagem se ID inválido
            return $response->withHeader('Location', '/feedback')->withStatus(302);
        }
        
        $feedbackModel = new Feedback();
        $feedback = $feedbackModel->buscarPorId($id);
        
        if (!$feedback) {
            // Redirecionar para listagem se feedback não encontrado
            return $response->withHeader('Location', '/feedback')->withStatus(302);
        }
        
        // Validação: OPERADOR ADMIN só pode ver feedbacks dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $feedbackOperadoresIds = $feedback['operadores_ids'] ?? [];
            
            // Se o feedback não tem operadores definidos (null), não permitir acesso
            // Se o feedback tem operadores, verificar se há interseção com os operadores do admin
            if (empty($feedbackOperadoresIds) || empty(array_intersect($operadoresIds, $feedbackOperadoresIds))) {
                // Redirecionar para listagem se não tiver permissão
                return $response->withHeader('Location', '/feedback')->withStatus(302);
            }
        }
        
        // Buscar perguntas do feedback
        $perguntas = $feedbackModel->buscarPerguntas($id);
        
        // Buscar estatísticas
        $estatisticas = $feedbackModel->buscarEstatisticas($id);
        
        // Buscar respostas (primeira página)
        $queryParams = $request->getQueryParams();
        $paginaRespostas = (int)($queryParams['pagina_respostas'] ?? 1);
        $filtrosRespostas = [
            'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
            'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
            'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
        ];
        $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
        
        $respostas = $feedbackModel->buscarRespostas($id, $paginaRespostas, 10, $filtrosRespostas);
        
        // Buscar operadores para filtros
        $pdo = getDatabase();
        $sqlOperadores = "SELECT id, nome FROM operadores WHERE ativo = 1 ORDER BY nome ASC";
        $stmtOperadores = $pdo->query($sqlOperadores);
        $operadores = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
        
        // Filtrar operadores para admin-operador (só pode ver seus próprios operadores)
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadores = array_filter($operadores, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            // Reindexar array após filtro
            $operadores = array_values($operadores);
        }
        
        // Filtrar operadores_configurados também (usado no template para seleção)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        return $this->render($response, 'feedback_detail.twig', [
            'title' => 'Detalhes do Feedback - Carris',
            'feedback' => $feedback,
            'perguntas' => $perguntas,
            'estatisticas' => $estatisticas,
            'respostas' => $respostas,
            'operadores' => $operadores,
            'operadores_configurados' => $operadoresConfigurados,
            'filtros_respostas' => $filtrosRespostas
        ]);
    }

    /**
     * Lista todos os feedbacks com dados básicos (JSON)
     * GET /api/feedback
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function list($request, $response, $args)
    {
        try {
            $feedbackModel = new Feedback();
            
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Buscar operador(es) do usuário
            $operadoresIds = array();
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = array((int)$cliente['operador_id']);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Obter parâmetros de paginação (opcionais)
            $queryParams = $request->getQueryParams();
            $pagina = isset($queryParams['pagina']) ? (int)$queryParams['pagina'] : 1;
            $porPagina = isset($queryParams['por_pagina']) ? (int)$queryParams['por_pagina'] : 100;
            
            // Filtrar por operadores do usuário (exceto Super Admin)
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $filtros = array();
            
            // Super Admin não tem restrições
            if (!PermissionMiddleware::isSuperAdmin() && !empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
            
            // Buscar feedbacks filtrados
            $resultado = $feedbackModel->listar($filtros, $pagina, $porPagina);
            
            // Buscar quais feedbacks o usuário já respondeu
            $feedbacksRespondidos = array();
            if (!empty($resultado['dados'])) {
                $feedbackIds = array_column($resultado['dados'], 'id');
                if (!empty($feedbackIds)) {
                    $pdo = getDatabase();
                    $placeholders = implode(',', array_fill(0, count($feedbackIds), '?'));
                    $sqlRespondidos = "SELECT DISTINCT feedback_id FROM feedback_respostas 
                                       WHERE feedback_id IN ($placeholders) AND usuario_id = ?";
                    $stmtRespondidos = $pdo->prepare($sqlRespondidos);
                    $stmtRespondidos->execute(array_merge($feedbackIds, [$usuarioId]));
                    $feedbacksRespondidos = array_column($stmtRespondidos->fetchAll(PDO::FETCH_ASSOC), 'feedback_id');
                }
            }
            
            // Retornar apenas dados básicos
            $dadosBasicos = array();
            foreach ($resultado['dados'] as $feedback) {
                // Garantir que os campos de recompensa sempre existam
                $recompensaOuro = isset($feedback['recompensa_moeda_ouro']) && $feedback['recompensa_moeda_ouro'] !== null 
                    ? (int)$feedback['recompensa_moeda_ouro'] 
                    : 0;
                $recompensaPrata = isset($feedback['recompensa_moeda_prata']) && $feedback['recompensa_moeda_prata'] !== null 
                    ? (int)$feedback['recompensa_moeda_prata'] 
                    : 0;
                
                // Processar imagem com URL completa
                $imagemUrl = null;
                if (!empty($feedback['imagem'])) {
                    $imagemUrl = UrlHelper::construirUrlCompleta($request, $feedback['imagem']);
                }
                
                $dadosBasicos[] = array(
                    'id' => $feedback['id'],
                    'nome' => $feedback['nome'],
                    'subtitulo' => isset($feedback['subtitulo']) ? $feedback['subtitulo'] : null,
                    'descricao' => isset($feedback['descricao']) ? $feedback['descricao'] : null,
                    'instrucoes' => isset($feedback['instrucoes']) && trim($feedback['instrucoes']) !== '' ? $feedback['instrucoes'] : null,
                    'imagem_url' => $imagemUrl,
                    'status' => $feedback['status'],
                    'data_expiracao' => $feedback['data_expiracao'],
                    'limite_respostas' => $feedback['limite_respostas'],
                    'recompensa_moeda_ouro' => $recompensaOuro,
                    'recompensa_moeda_prata' => $recompensaPrata,
                    'respondido' => in_array($feedback['id'], $feedbacksRespondidos)
                );
            }
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => $dadosBasicos,
                'paginacao' => array(
                    'total' => $resultado['total'],
                    'pagina' => $resultado['pagina'],
                    'total_paginas' => $resultado['total_paginas'],
                    'por_pagina' => $resultado['por_pagina']
                )
            )));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao listar feedbacks: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao listar feedbacks'
            )));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Retorna um feedback específico com dados completos (JSON)
     * GET /api/feedback/{id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function show($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            $feedbackModel = new Feedback();
            $feedback = $feedbackModel->buscarPorId($id);
            
            if (!$feedback) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                )));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se é requisição da API externa (tem atributos) ou dashboard (tem sessão)
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            $isApiRequest = !empty($usuarioId) && !empty($usuarioTipo);
            
            // Se for API externa, verificar operadores
            if ($isApiRequest) {
                // Buscar operador(es) do usuário
                $operadoresIds = array();
                if ($usuarioTipo === 'cliente') {
                    $clienteModel = new Cliente();
                    $cliente = $clienteModel->buscarPorId($usuarioId);
                    if ($cliente && isset($cliente['operador_id'])) {
                        $operadoresIds = array((int)$cliente['operador_id']);
                    }
                } else {
                    // funcionario
                    $funcionarioModel = new Funcionario();
                    $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                    if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                        $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                    }
                }
                
                // Verificar se o feedback pertence a algum dos operadores do usuário (exceto Super Admin)
                require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
                $temAcesso = PermissionMiddleware::isSuperAdmin(); // Super Admin tem acesso total
                
                if (!$temAcesso && !empty($operadoresIds) && isset($feedback['operadores_ids']) && is_array($feedback['operadores_ids'])) {
                    foreach ($operadoresIds as $operadorId) {
                        if (in_array($operadorId, $feedback['operadores_ids'])) {
                            $temAcesso = true;
                            break;
                        }
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode(array(
                        'success' => false,
                        'message' => 'Acesso negado. Este feedback não pertence aos seus operadores.'
                    )));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
                }
            } else {
                // Se for dashboard, verificar permissão para admin-operador
                require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
                if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                    $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                    $feedbackOperadoresIds = $feedback['operadores_ids'] ?? [];
                    
                    // Se o feedback não tem operadores definidos (null), não permitir acesso
                    // Se o feedback tem operadores, verificar se há interseção com os operadores do admin
                    if (empty($feedbackOperadoresIds) || empty(array_intersect($operadoresIds, $feedbackOperadoresIds))) {
                        $response->getBody()->write(json_encode(array(
                            'success' => false,
                            'message' => 'Acesso negado. Este feedback não pertence aos seus operadores.'
                        )));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
                    }
                }
            }
            
            // Calcular valor_ganhar e moeda_tipo baseado em recompensa_moeda_ouro e recompensa_moeda_prata
            $recompensaOuro = isset($feedback['recompensa_moeda_ouro']) ? (int)$feedback['recompensa_moeda_ouro'] : 0;
            $recompensaPrata = isset($feedback['recompensa_moeda_prata']) ? (int)$feedback['recompensa_moeda_prata'] : 0;
            $valorGanhar = 0;
            $moedaTipo = '';
            
            // Determinar valor e tipo de moeda
            if ($recompensaOuro > 0 && $recompensaPrata > 0) {
                // Se ambos têm valor, usar "ouro_prata" e o valor do ouro (ou média se diferentes)
                $moedaTipo = 'ouro_prata';
                $valorGanhar = $recompensaOuro; // Usar o valor do ouro como referência
            } else if ($recompensaOuro > 0) {
                $moedaTipo = 'ouro';
                $valorGanhar = $recompensaOuro;
            } else if ($recompensaPrata > 0) {
                $moedaTipo = 'prata';
                $valorGanhar = $recompensaPrata;
            } else {
                $moedaTipo = ''; // Padrão vazio
                $valorGanhar = 0;
            }
            
            // Adicionar campos calculados ao feedback
            $feedback['valor_ganhar'] = $valorGanhar;
            $feedback['moeda_tipo'] = $moedaTipo;
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => $feedback
            )));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar feedback: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao buscar feedback'
            )));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Retorna resposta específica de um usuário (JSON)
     * GET /dashboard/api/feedback/{id}/resposta/{usuario_id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function getRespostaUsuario($request, $response, $args)
    {
        try {
            $feedbackId = (int)$args['id'];
            $usuarioId = (int)$args['usuario_id'];
            
            $feedbackModel = new Feedback();
            $resposta = $feedbackModel->buscarRespostaUsuario($feedbackId, $usuarioId);
            
            if (!$resposta) {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode(['success' => false, 'message' => 'Resposta não encontrada']));
            }
            
            return $response->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode(['success' => true, 'data' => $resposta]));
                
        } catch (Exception $e) {
            error_log('Erro ao buscar resposta: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode(['success' => false, 'message' => 'Erro ao buscar resposta']));
        }
    }

    /**
     * Cria um novo feedback (POST)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function store($request, $response, $args)
    {
        try {
            // Tentar pegar dados de múltiplas fontes
            $dados = [];
            
            // Para multipart/form-data, o Slim Framework coloca os dados em $_POST
            // e também em getParsedBody()
            // Prioridade 1: $_POST (sempre funciona com multipart/form-data)
            if (!empty($_POST)) {
                $dados = $_POST;
            }
            // Prioridade 2: ParsedBody (também funciona com multipart/form-data)
            elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            }
            
            // Se ainda não tem dados, tentar ler do body como string (para JSON)
            if (empty($dados)) {
                $contentType = $request->getHeaderLine('Content-Type');
                if (strpos($contentType, 'application/json') !== false) {
                    $body = (string)$request->getBody();
                    if (!empty($body)) {
                        $json = json_decode($body, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                            $dados = $json;
                        }
                    }
                }
            }
            
            // Se não recebeu dados
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Processar upload de imagem se houver (ANTES da validação para não perder dados)
            $imagem = null;
            $uploadedFiles = $request->getUploadedFiles();
            if (!empty($uploadedFiles['imagem'])) {
                try {
                    $imagem = $this->processarUploadImagem($uploadedFiles['imagem']);
                } catch (Exception $e) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
            }
            
            // Debug: log dos dados recebidos (apenas em desenvolvimento)
            if (empty($dados)) {
                error_log('DEBUG FeedbackController::store - Dados vazios. $_POST: ' . print_r($_POST, true));
                error_log('DEBUG FeedbackController::store - ParsedBody: ' . print_r($request->getParsedBody(), true));
                error_log('DEBUG FeedbackController::store - Content-Type: ' . $request->getHeaderLine('Content-Type'));
            }
            
            // Validação de campos obrigatórios
            // Nota: 'operador' não está na lista pois será preenchido automaticamente com o operador do usuário logado
            $camposObrigatorios = ['nome', 'data_expiracao', 'limite_respostas', 'descricao', 'instrucoes', 'nivel', 'experiencia', 'recompensa_moeda_ouro', 'recompensa_moeda_prata'];
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
                // Verificar se o campo existe e não está vazio
                if (!isset($dados[$campo]) || 
                    ($dados[$campo] !== '0' && $dados[$campo] !== 0 && empty($dados[$campo]))) {
                    $camposVazios[] = $campo;
                }
            }
            
            if (!empty($camposVazios)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Campos obrigatórios não preenchidos: ' . implode(', ', $camposVazios)
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Validar formato de data
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Processar e validar operadores (obrigatório)
            $operadores = [];
            if (isset($dados['operadores']) && is_array($dados['operadores']) && !empty($dados['operadores'])) {
                $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            } elseif (!empty($dados['operador'])) {
                if (is_string($dados['operador'])) {
                    // Se for string, pode ser um único ID ou múltiplos separados por vírgula
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operador'])), 'is_numeric'));
                } elseif (is_array($dados['operador'])) {
                    $operadores = array_map('intval', array_filter($dados['operador'], 'is_numeric'));
                }
            }
            
            // Validar que pelo menos um operador foi selecionado (obrigatório)
            if (empty($operadores)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Por favor, selecione pelo menos um operador'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar que admin-operador só pode selecionar operadores que pertencem a ele
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode criar feedback para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Validar nível
            $niveisValidos = ['basico', 'intermedio', 'avancado'];
            if (!empty($dados['nivel']) && !in_array($dados['nivel'], $niveisValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nível inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            $feedbackModel = new Feedback();
            $statusCriacao = $dados['status'] ?? 'rascunho';
            $id = $feedbackModel->criar([
                'imagem' => $imagem,
                'nome' => trim($dados['nome']),
                'data_expiracao' => $dados['data_expiracao'],
                'limite_respostas' => (int)$dados['limite_respostas'],
                'descricao' => trim($dados['descricao']),
                'instrucoes' => trim($dados['instrucoes']),
                'operadores' => $operadores,
                'nivel' => $dados['nivel'] ?? null,
                'experiencia' => isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0,
                'recompensa_moeda_ouro' => isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0,
                'recompensa_moeda_prata' => isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0,
                'status' => $statusCriacao
            ]);
            
            // Se foi criado como publicado, criar notificações
            if ($statusCriacao === 'publicado') {
                $feedback = $feedbackModel->buscarPorId($id);
                if ($feedback) {
                    $this->criarNotificacoesNovoFeedback($feedback);
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Feedback criado com sucesso',
                'id' => $id
            ]));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar feedback: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro no banco de dados ao criar feedback'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        } catch (Exception $e) {
            error_log('Erro ao criar feedback: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar feedback: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Atualiza um feedback existente (PUT)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function update($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            
            // Tentar pegar dados de múltiplas fontes
            // Agora sempre usamos POST para atualizações, então $_POST deve funcionar
            $dados = [];
            
            // Prioridade 1: $_POST (sempre funciona com multipart/form-data em POST)
            if (!empty($_POST)) {
                $dados = $_POST;
            }
            // Prioridade 2: getParsedBody (também funciona com multipart/form-data)
            elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            }
            // Prioridade 3: Tentar JSON (para PUT sem arquivos)
            else {
                $body = (string)$request->getBody();
                if (!empty($body)) {
                    $json = json_decode($body, true);
                    if (json_last_error() === JSON_ERROR_NONE && !empty($json)) {
                        $dados = $json;
                    } else {
                        // Tentar parsear como form-urlencoded
                        parse_str($body, $parsed);
                        if (!empty($parsed)) {
                            $dados = $parsed;
                        }
                    }
                }
            }
            
            // Buscar feedback existente para mesclar dados (fazer ANTES de verificar se $dados está vazio)
            $feedbackModel = new Feedback();
            $feedbackExistente = $feedbackModel->buscarPorId($id);
            
            // Se não encontrou o feedback, retornar erro
            if (!$feedbackExistente) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Normalizar nomes de campos (pode vir como camelCase do formulário HTML)
            // Converter nomes do formulário HTML para os nomes esperados pelo backend
            if (isset($dados['dataExpiracao']) && !isset($dados['data_expiracao'])) {
                $dados['data_expiracao'] = $dados['dataExpiracao'];
                unset($dados['dataExpiracao']);
            }
            if (isset($dados['limiteRespostas']) && !isset($dados['limite_respostas'])) {
                $dados['limite_respostas'] = $dados['limiteRespostas'];
                unset($dados['limiteRespostas']);
            }
            
            // Mesclar dados recebidos com dados existentes (atualização parcial)
            // Se um campo não foi enviado ou está vazio, usar o valor existente
            $dadosAtualizados = [];
            
            // Nome
            if (isset($dados['nome']) && trim($dados['nome']) !== '') {
                $dadosAtualizados['nome'] = trim($dados['nome']);
            } else {
                $dadosAtualizados['nome'] = $feedbackExistente['nome'];
            }
            
            // Data de expiração
            if (isset($dados['data_expiracao']) && trim($dados['data_expiracao']) !== '') {
                $dadosAtualizados['data_expiracao'] = trim($dados['data_expiracao']);
            } else {
                $dadosAtualizados['data_expiracao'] = $feedbackExistente['data_expiracao'];
            }
            
            // Limite de respostas
            if (isset($dados['limite_respostas']) && $dados['limite_respostas'] !== '' && $dados['limite_respostas'] !== null) {
                $dadosAtualizados['limite_respostas'] = (int)$dados['limite_respostas'];
            } else {
                $dadosAtualizados['limite_respostas'] = $feedbackExistente['limite_respostas'];
            }
            
            // Descrição
            if (isset($dados['descricao']) && trim($dados['descricao']) !== '') {
                $dadosAtualizados['descricao'] = trim($dados['descricao']);
            } else {
                $dadosAtualizados['descricao'] = $feedbackExistente['descricao'];
            }
            
            // Instruções
            if (isset($dados['instrucoes']) && trim($dados['instrucoes']) !== '') {
                $dadosAtualizados['instrucoes'] = trim($dados['instrucoes']);
            } else {
                $dadosAtualizados['instrucoes'] = $feedbackExistente['instrucoes'];
            }
            
            // Nível
            if (isset($dados['nivel']) && trim($dados['nivel']) !== '') {
                $dadosAtualizados['nivel'] = trim($dados['nivel']);
            } else {
                $dadosAtualizados['nivel'] = $feedbackExistente['nivel'];
            }
            
            // Experiência
            if (isset($dados['experiencia']) && $dados['experiencia'] !== '' && $dados['experiencia'] !== null) {
                $dadosAtualizados['experiencia'] = (int)$dados['experiencia'];
            } else {
                $dadosAtualizados['experiencia'] = $feedbackExistente['experiencia'] ?? 0;
            }
            
            // Recompensa Moeda Ouro
            if (isset($dados['recompensa_moeda_ouro']) && $dados['recompensa_moeda_ouro'] !== '' && $dados['recompensa_moeda_ouro'] !== null) {
                $dadosAtualizados['recompensa_moeda_ouro'] = (int)$dados['recompensa_moeda_ouro'];
            } else {
                $dadosAtualizados['recompensa_moeda_ouro'] = $feedbackExistente['recompensa_moeda_ouro'] ?? 0;
            }
            
            // Recompensa Moeda Prata
            if (isset($dados['recompensa_moeda_prata']) && $dados['recompensa_moeda_prata'] !== '' && $dados['recompensa_moeda_prata'] !== null) {
                $dadosAtualizados['recompensa_moeda_prata'] = (int)$dados['recompensa_moeda_prata'];
            } else {
                $dadosAtualizados['recompensa_moeda_prata'] = $feedbackExistente['recompensa_moeda_prata'] ?? 0;
            }
            
            // Status
            if (isset($dados['status']) && trim($dados['status']) !== '') {
                $dadosAtualizados['status'] = trim($dados['status']);
            } else {
                $dadosAtualizados['status'] = $feedbackExistente['status'] ?? 'rascunho';
            }
            
            // Processar e validar operadores (obrigatório)
            $operadores = [];
            if (isset($dados['operadores']) && is_array($dados['operadores']) && !empty($dados['operadores'])) {
                $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
            } elseif (isset($dados['operador']) && $dados['operador'] !== '' && $dados['operador'] !== null) {
                if (is_string($dados['operador'])) {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operador'])), 'is_numeric'));
                } elseif (is_array($dados['operador'])) {
                    $operadores = array_map('intval', array_filter($dados['operador'], 'is_numeric'));
                }
            }
            
            // Validar que pelo menos um operador foi selecionado (obrigatório)
            if (empty($operadores)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Por favor, selecione pelo menos um operador'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar que admin-operador só pode selecionar operadores que pertencem a ele
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode atualizar feedback para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Passar operadores como array para o model (será processado corretamente)
            $dadosAtualizados['operadores'] = $operadores;
            
            // Substituir $dados pelos dados mesclados
            $dados = $dadosAtualizados;
            
            // Garantir que todos os campos obrigatórios estejam preenchidos (sem validação de erro)
            // Apenas preencher com valores existentes se estiverem vazios
            if (empty($dados['nome']) || trim($dados['nome']) === '') {
                $dados['nome'] = $feedbackExistente['nome'];
            }
            if (empty($dados['data_expiracao']) || trim($dados['data_expiracao']) === '') {
                $dados['data_expiracao'] = $feedbackExistente['data_expiracao'];
            }
            if (empty($dados['limite_respostas']) || $dados['limite_respostas'] === '' || $dados['limite_respostas'] === null) {
                $dados['limite_respostas'] = $feedbackExistente['limite_respostas'];
            }
            if (empty($dados['descricao']) || trim($dados['descricao']) === '') {
                $dados['descricao'] = $feedbackExistente['descricao'];
            }
            if (empty($dados['instrucoes']) || trim($dados['instrucoes']) === '') {
                $dados['instrucoes'] = $feedbackExistente['instrucoes'];
            }
            // Operadores já foram processados e validados acima, não precisa validar novamente aqui
            if (empty($dados['nivel']) || trim($dados['nivel']) === '') {
                $dados['nivel'] = $feedbackExistente['nivel'];
            }
            if (!isset($dados['experiencia']) || $dados['experiencia'] === '' || $dados['experiencia'] === null) {
                $dados['experiencia'] = $feedbackExistente['experiencia'] ?? 0;
            }
            if (!isset($dados['recompensa_moeda_ouro']) || $dados['recompensa_moeda_ouro'] === '' || $dados['recompensa_moeda_ouro'] === null) {
                $dados['recompensa_moeda_ouro'] = $feedbackExistente['recompensa_moeda_ouro'] ?? 0;
            }
            if (!isset($dados['recompensa_moeda_prata']) || $dados['recompensa_moeda_prata'] === '' || $dados['recompensa_moeda_prata'] === null) {
                $dados['recompensa_moeda_prata'] = $feedbackExistente['recompensa_moeda_prata'] ?? 0;
            }
            
            // Validar formato de data
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Usar $feedbackExistente como $feedbackAtual para manter compatibilidade
            // (já foi buscado acima no início do método)
            $feedbackAtual = $feedbackExistente;
            if (!$feedbackAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se deve remover a imagem
            $removerImagem = !empty($dados['remover_imagem']) && $dados['remover_imagem'] === '1';
            
            // Processar upload de imagem se houver
            $uploadedFiles = $request->getUploadedFiles();
            if (!empty($uploadedFiles['imagem'])) {
                // Se houver nova imagem, deletar a antiga
                if (!empty($feedbackAtual['imagem'])) {
                    $this->deletarImagem($feedbackAtual['imagem']);
                }
                try {
                    $imagem = $this->processarUploadImagem($uploadedFiles['imagem']);
                    $dados['imagem'] = $imagem;
                } catch (Exception $e) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
            } elseif ($removerImagem) {
                // Se foi solicitado remover a imagem, deletar do servidor e banco
                if (!empty($feedbackAtual['imagem'])) {
                    $this->deletarImagem($feedbackAtual['imagem']);
                }
                $dados['imagem'] = null;
            } else {
                // Se não houver nova imagem e não foi solicitado remover, manter a atual
                $dados['imagem'] = $feedbackAtual['imagem'] ?? null;
            }
            
            // Remover flag do array de dados antes de salvar
            unset($dados['remover_imagem']);
            
            // Operadores já foram processados e validados acima (linhas 826-865)
            // Não processar novamente aqui para evitar sobrescrever com array vazio
            // Remover 'operador' do array caso exista, pois usamos 'operadores'
            if (isset($dados['operador'])) {
                unset($dados['operador']);
            }
            
            // Validar nível
            $niveisValidos = ['basico', 'intermedio', 'avancado'];
            if (!empty($dados['nivel']) && !in_array($dados['nivel'], $niveisValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nível inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Limpar e validar dados
            $dados['nome'] = trim($dados['nome']);
            $dados['descricao'] = trim($dados['descricao']);
            $dados['instrucoes'] = trim($dados['instrucoes']);
            $dados['limite_respostas'] = (int)$dados['limite_respostas'];
            $dados['experiencia'] = isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0;
            $dados['recompensa_moeda_ouro'] = isset($dados['recompensa_moeda_ouro']) ? (int)$dados['recompensa_moeda_ouro'] : 0;
            $dados['recompensa_moeda_prata'] = isset($dados['recompensa_moeda_prata']) ? (int)$dados['recompensa_moeda_prata'] : 0;
            
            // Atualizar feedback (modelo já foi instanciado acima)
            $sucesso = $feedbackModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado ou erro ao atualizar'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Feedback atualizado com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar feedback: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar feedback: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Exclui um feedback (DELETE)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function delete($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            $feedbackModel = new Feedback();
            
            // Buscar feedback antes de excluir para deletar imagem
            $feedback = $feedbackModel->buscarPorId($id);
            if (!$feedback) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se tem respostas
            $estatisticas = $feedbackModel->buscarEstatisticas($id);
            $totalRespostas = $estatisticas['enviados'] ?? 0;
            
            if ($totalRespostas > 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Não é possível apagar um feedback que possui respostas. Use a opção "Arquivar" ao invés disso.'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Deletar imagem do servidor se existir
            if (!empty($feedback['imagem'])) {
                $this->deletarImagem($feedback['imagem']);
            }
            
            // Fazer soft delete no banco
            $sucesso = $feedbackModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir feedback'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Feedback excluído com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir feedback: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir feedback: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Atualiza apenas o status de um feedback
     * POST /dashboard/api/feedback/{id}/status
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function updateStatus($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            $feedbackModel = new Feedback();
            
            // Buscar feedback
            $feedback = $feedbackModel->buscarPorId($id);
            if (!$feedback) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Obter novo status do body
            $body = (string)$request->getBody();
            $data = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE || empty($data['status'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status não fornecido ou inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            $novoStatus = trim($data['status']);
            $statusValidos = ['rascunho', 'publicado', 'expirado', 'arquivado'];
            
            if (!in_array($novoStatus, $statusValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status inválido. Valores permitidos: ' . implode(', ', $statusValidos)
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Se estiver publicando um rascunho, verificar se a data de expiração já passou
            $statusAlterado = false;
            if ($novoStatus === 'publicado' && $feedback['status'] === 'rascunho') {
                if (!empty($feedback['data_expiracao'])) {
                    $dataExpiracao = new \DateTime($feedback['data_expiracao']);
                    $hoje = new \DateTime();
                    
                    // Se a data de expiração já passou, publicar como expirado
                    if ($dataExpiracao < $hoje) {
                        $novoStatus = 'expirado';
                        $statusAlterado = true;
                    }
                }
            }
            
            // Buscar status anterior
            $statusAnterior = $feedback['status'];
            
            // Atualizar apenas o status
            $dados = ['status' => $novoStatus];
            $sucesso = $feedbackModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar status do feedback'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            // Se foi publicado (mudou de rascunho para publicado), criar notificações
            if ($novoStatus === 'publicado' && $statusAnterior === 'rascunho' && !$statusAlterado) {
                $this->criarNotificacoesNovoFeedback($feedback);
            }
            
            // Mensagem personalizada se o status foi alterado automaticamente
            $mensagem = 'Status atualizado com sucesso';
            if ($statusAlterado) {
                $mensagem = 'O feedback foi publicado como expirado porque a data de expiração já passou.';
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => $mensagem,
                'data' => ['status' => $novoStatus]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar status do feedback: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar status: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Atualiza apenas o status de um feedback diretamente no banco de dados
     * POST /dashboard/api/feedback/{id}/status/direct
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function updateStatusDirect($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            
            // Obter novo status do body
            $body = (string)$request->getBody();
            $data = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE || empty($data['status'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status não fornecido ou inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            $novoStatus = trim($data['status']);
            $statusValidos = ['rascunho', 'publicado', 'expirado', 'arquivado'];
            
            if (!in_array($novoStatus, $statusValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status inválido. Valores permitidos: ' . implode(', ', $statusValidos)
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Atualizar diretamente no banco de dados
            $pdo = getDatabase();
            $sql = "UPDATE feedback SET status = :status WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $sucesso = $stmt->execute([
                'id' => $id,
                'status' => $novoStatus
            ]);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar status do feedback no banco de dados'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Status atualizado com sucesso diretamente no banco de dados',
                'data' => ['status' => $novoStatus]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar status diretamente: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar status: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Processa upload de imagem
     * 
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @return string|null Caminho do arquivo ou null
     */
    private function processarUploadImagem($uploadedFile)
    {
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return null;
        }
        
        // Validar tipo de arquivo
        $tiposPermitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $tipoArquivo = $uploadedFile->getClientMediaType();
        
        if (!in_array($tipoArquivo, $tiposPermitidos)) {
            throw new Exception('Tipo de arquivo não permitido. Use: JPEG, PNG, GIF ou WEBP');
        }
        
        // Criar diretório se não existir
        $uploadDir = __DIR__ . '/../assets/images/feedback/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Gerar nome único SEMPRE como .jpg
        $nomeArquivo = uniqid('feedback_', true) . '.jpg';
        $caminhoCompleto = $uploadDir . $nomeArquivo;
        
        // Mover arquivo temporário primeiro
        $caminhoTemp = $uploadDir . uniqid('temp_', true);
        $uploadedFile->moveTo($caminhoTemp);
        
        // Converter para JPG se necessário
        require_once __DIR__ . '/../helpers/ImageHelper.php';
        try {
            ImageHelper::converterParaJPG($caminhoTemp, $caminhoCompleto, 90);
        } catch (Exception $e) {
            // Se falhar, tentar usar o arquivo original
            if (file_exists($caminhoTemp)) {
                unlink($caminhoTemp);
            }
            throw new Exception('Erro ao processar imagem: ' . $e->getMessage());
        }
        
        // Retornar caminho relativo
        return 'assets/images/feedback/' . $nomeArquivo;
    }

    /**
     * Valida e converte formato de data
     * 
     * @param string $data Data no formato dd/mm/yyyy ou yyyy-mm-dd
     * @return string|false Data no formato yyyy-mm-dd ou false se inválida
     */
    private function validarData(string $data): string|false
    {
        // Remover espaços
        $data = trim($data);
        
        // Tentar formato dd/mm/yyyy
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $matches)) {
            $dia = (int)$matches[1];
            $mes = (int)$matches[2];
            $ano = (int)$matches[3];
            
            if (checkdate($mes, $dia, $ano)) {
                return sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
            }
        }
        
        // Tentar formato yyyy-mm-dd
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $matches)) {
            $ano = (int)$matches[1];
            $mes = (int)$matches[2];
            $dia = (int)$matches[3];
            
            if (checkdate($mes, $dia, $ano)) {
                return $data;
            }
        }
        
        return false;
    }

    /**
     * Deleta uma imagem do servidor
     * 
     * @param string $caminhoImagem Caminho relativo da imagem
     * @return bool
     */
    private function deletarImagem(string $caminhoImagem): bool
    {
        if (empty($caminhoImagem)) {
            return false;
        }
        
        // Construir caminho completo
        $caminhoCompleto = __DIR__ . '/../' . $caminhoImagem;
        
        // Verificar se arquivo existe e deletar
        if (file_exists($caminhoCompleto) && is_file($caminhoCompleto)) {
            try {
                return unlink($caminhoCompleto);
            } catch (Exception $e) {
                error_log('Erro ao deletar imagem: ' . $e->getMessage());
                return false;
            }
        }
        
        return false;
    }

    /**
     * Cria uma nova pergunta
     */
    public function criarPergunta($request, $response, $args)
    {
        try {
            $feedbackId = (int)($args['id'] ?? 0);
            
            if ($feedbackId <= 0) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'ID do feedback inválido'
                    ]));
            }
            
            // Obter dados do body (pode ser JSON ou form-data)
            $body = $request->getParsedBody();
            
            // Se não vier no parsedBody, tentar ler como JSON
            if (empty($body)) {
                $contentType = $request->getHeaderLine('Content-Type');
                if (strpos($contentType, 'application/json') !== false) {
                    $rawBody = (string)$request->getBody();
                    if (!empty($rawBody)) {
                        $body = json_decode($rawBody, true);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            $body = [];
                        }
                    }
                }
            }
            
            // Validar dados básicos
            if (empty($body) || !is_array($body)) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Dados não recebidos ou formato inválido'
                    ]));
            }
            
            // Validar campos obrigatórios
            if (empty($body['pergunta']) || trim($body['pergunta']) === '') {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'O texto da pergunta é obrigatório'
                    ]));
            }
            
            if (empty($body['tipo'])) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'O tipo da pergunta é obrigatório'
                    ]));
            }
            
            // Validar tipo
            $tiposValidos = ['selecao_multipla', 'selecao_unica', 'texto', 'avaliacao_qualidade', 'avaliacao_dificuldade'];
            if (!in_array($body['tipo'], $tiposValidos)) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Tipo de pergunta inválido'
                    ]));
            }
            
            $feedbackModel = new Feedback();
            
            // Preparar dados
            $dados = [
                'pergunta' => trim($body['pergunta']),
                'descricao' => isset($body['descricao']) ? trim($body['descricao']) : null,
                'tipo' => $body['tipo'],
                'obrigatoria' => isset($body['obrigatoria']) ? (int)$body['obrigatoria'] : 1
            ];
            
            // Processar opções se necessário
            if ($body['tipo'] === 'selecao_multipla' || $body['tipo'] === 'selecao_unica') {
                if (!empty($body['opcoes'])) {
                    // Se for array, usar diretamente
                    if (is_array($body['opcoes'])) {
                        $dados['opcoes'] = $body['opcoes'];
                    } 
                    // Se for string JSON, decodificar
                    elseif (is_string($body['opcoes'])) {
                        $opcoesDecoded = json_decode($body['opcoes'], true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($opcoesDecoded)) {
                            $dados['opcoes'] = $opcoesDecoded;
                        } else {
                            // Se não for JSON válido, tratar como array simples
                            $dados['opcoes'] = [['texto' => $body['opcoes']]];
                        }
                    }
                }
            }
            
            // Criar pergunta
            $perguntaId = $feedbackModel->criarPergunta($feedbackId, $dados);
            
            $successResponse = [
                'success' => true,
                'message' => 'Pergunta criada com sucesso',
                'data' => ['id' => $perguntaId]
            ];
            
            return $response
                ->withStatus(201)
                ->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode($successResponse, JSON_UNESCAPED_UNICODE));
                
        } catch (Exception $e) {
            error_log('Erro ao criar pergunta: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            $statusCode = 500;
            $message = 'Erro ao criar pergunta';
            
            // Se for erro de validação, retornar 400
            if (strpos($e->getMessage(), 'obrigatório') !== false || 
                strpos($e->getMessage(), 'inválido') !== false ||
                strpos($e->getMessage(), 'não encontrado') !== false) {
                $statusCode = 400;
                $message = $e->getMessage();
            }
            
            $errorResponse = [
                'success' => false,
                'message' => $message
            ];
            
            return $response
                ->withStatus($statusCode)
                ->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode($errorResponse, JSON_UNESCAPED_UNICODE));
        }
    }
    
    /**
     * Atualiza uma pergunta existente
     */
    public function atualizarPergunta($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['pergunta_id'];
            $body = $request->getParsedBody();
            
            $feedbackModel = new Feedback();
            
            // Preparar dados - permitir atualização parcial
            $dados = [];
            
            // Se enviou apenas opções (reordenação), atualizar apenas opções
            if (isset($body['opcoes']) && !isset($body['pergunta']) && !isset($body['tipo'])) {
                $dados['opcoes'] = $body['opcoes'];
                
                $sucesso = $feedbackModel->atualizarPerguntaOpcoes($perguntaId, $dados['opcoes']);
                
                if ($sucesso) {
                    return $response->withHeader('Content-Type', 'application/json')
                        ->getBody()->write(json_encode([
                            'success' => true,
                            'message' => 'Opções atualizadas com sucesso'
                        ]));
                } else {
                    return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                        ->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Pergunta não encontrada'
                        ]));
                }
            }
            
            // Validar dados para atualização completa
            if (empty($body['pergunta']) || empty($body['tipo'])) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Pergunta e tipo são obrigatórios'
                    ]));
            }
            
            // Preparar dados para atualização completa
            $dados = [
                'pergunta' => trim($body['pergunta']),
                'descricao' => isset($body['descricao']) ? trim($body['descricao']) : null,
                'tipo' => $body['tipo'],
                'obrigatoria' => isset($body['obrigatoria']) ? (int)$body['obrigatoria'] : 1
            ];
            
            // Adicionar opções se necessário
            if (($body['tipo'] === 'selecao_multipla' || $body['tipo'] === 'selecao_unica') && !empty($body['opcoes'])) {
                $dados['opcoes'] = $body['opcoes'];
            }
            
            $sucesso = $feedbackModel->atualizarPergunta($perguntaId, $dados);
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Pergunta atualizada com sucesso'
                    ]));
            } else {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Pergunta não encontrada'
                    ]));
            }
                
        } catch (Exception $e) {
            error_log('Erro ao atualizar pergunta: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar pergunta: ' . $e->getMessage()
                ]));
        }
    }
    
    /**
     * Exclui uma pergunta
     */
    public function excluirPergunta($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['pergunta_id'];
            
            $feedbackModel = new Feedback();
            $sucesso = $feedbackModel->excluirPergunta($perguntaId);
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Pergunta excluída com sucesso'
                    ]));
            } else {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Pergunta não encontrada'
                    ]));
            }
                
        } catch (Exception $e) {
            error_log('Erro ao excluir pergunta: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir pergunta: ' . $e->getMessage()
                ]));
        }
    }
    
    /**
     * Adiciona uma opção a uma pergunta
     */
    public function adicionarOpcao($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['pergunta_id'];
            $body = $request->getParsedBody();
            
            if (empty($body['texto'])) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Texto da opção é obrigatório'
                    ]));
            }
            
            $feedbackModel = new Feedback();
            $sucesso = $feedbackModel->adicionarOpcao($perguntaId, trim($body['texto']));
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Opção adicionada com sucesso'
                    ]));
            } else {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Pergunta não encontrada'
                    ]));
            }
                
        } catch (Exception $e) {
            error_log('Erro ao adicionar opção: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao adicionar opção: ' . $e->getMessage()
                ]));
        }
    }
    
    /**
     * Remove uma opção de uma pergunta
     */
    public function removerOpcao($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['pergunta_id'];
            $opcaoId = (int)$args['opcao_id'];
            
            $feedbackModel = new Feedback();
            $sucesso = $feedbackModel->removerOpcao($perguntaId, $opcaoId);
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Opção removida com sucesso'
                    ]));
            } else {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Pergunta ou opção não encontrada'
                    ]));
            }
                
        } catch (Exception $e) {
            error_log('Erro ao remover opção: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao remover opção: ' . $e->getMessage()
                ]));
        }
    }
    
    /**
     * Reordena as perguntas de um feedback
     */
    public function reordenarPerguntas($request, $response, $args)
    {
        try {
            $feedbackId = (int)$args['id'];
            $body = $request->getParsedBody();
            
            if (empty($body['ordem']) || !is_array($body['ordem'])) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Array de ordem é obrigatório'
                    ]));
            }
            
            $feedbackModel = new Feedback();
            $sucesso = $feedbackModel->reordenarPerguntas($feedbackId, $body['ordem']);
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Ordem das perguntas atualizada com sucesso'
                    ]));
            } else {
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao reordenar perguntas'
                    ]));
            }
                
        } catch (Exception $e) {
            error_log('Erro ao reordenar perguntas: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao reordenar perguntas: ' . $e->getMessage()
                ]));
        }
    }

    /**
     * Retorna as perguntas de um feedback (API)
     * GET /api/feedback/{id}/perguntas
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function perguntas($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            $feedbackModel = new Feedback();
            
            // Buscar feedback
            $feedback = $feedbackModel->buscarPorId($id);
            
            if (!$feedback) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se está publicado
            if ($feedback['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não está disponível'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar permissão por operador
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Log para debug
            error_log('DEBUG perguntas() - Usuario ID: ' . $usuarioId . ' Tipo: ' . $usuarioTipo);
            error_log('DEBUG perguntas() - Feedback operadores_ids: ' . json_encode($feedback['operadores_ids'] ?? null));
            
            $operadoresIds = array();
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = array((int)$cliente['operador_id']);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            error_log('DEBUG perguntas() - Usuario operadores_ids: ' . json_encode($operadoresIds));
            
            // Verificar acesso - SOMENTE se:
            // 1. O feedback TEM operadores definidos
            // 2. O usuário TEM operadores definidos
            // 3. Há pelo menos um operador em comum
            // Super Admin tem acesso total
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $temAcesso = PermissionMiddleware::isSuperAdmin();
            
            if (!$temAcesso && !empty($operadoresIds) && isset($feedback['operadores_ids']) && is_array($feedback['operadores_ids']) && !empty($feedback['operadores_ids'])) {
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $feedback['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
            }
            
            if (!$temAcesso && !PermissionMiddleware::isSuperAdmin()) {
                error_log('DEBUG perguntas() - ACESSO NEGADO - sem operadores em comum');
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este feedback não está disponível para seu operador'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            error_log('DEBUG perguntas() - ACESSO PERMITIDO');
            
            // Buscar perguntas
            $perguntas = $feedbackModel->buscarPerguntas($id);
            
            // Verificar se o usuário já respondeu este feedback
            $pdo = getDatabase();
            $sqlRespondido = "SELECT COUNT(*) as total FROM feedback_respostas 
                              WHERE feedback_id = :feedback_id AND usuario_id = :usuario_id";
            $stmtRespondido = $pdo->prepare($sqlRespondido);
            $stmtRespondido->execute([
                'feedback_id' => $id,
                'usuario_id' => $usuarioId
            ]);
            $respondido = (int)$stmtRespondido->fetch(PDO::FETCH_ASSOC)['total'] > 0;
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'feedback_id' => $feedback['id'],
                    'feedback_nome' => $feedback['nome'],
                    'instrucoes' => isset($feedback['instrucoes']) && trim($feedback['instrucoes']) !== '' ? $feedback['instrucoes'] : null,
                    'respondido' => $respondido,
                    'perguntas' => $perguntas
                ]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar perguntas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar perguntas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Recebe e grava respostas de um feedback (API)
     * POST /api/feedback/{id}/responder
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function responder($request, $response, $args)
    {
        try {
            $feedbackId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            
            // Obter dados do body
            $body = $request->getParsedBody();
            if (empty($body)) {
                $rawBody = (string)$request->getBody();
                if (!empty($rawBody)) {
                    $body = json_decode($rawBody, true);
                }
            }
            
            // Validar dados
            if (empty($body['respostas']) || !is_array($body['respostas'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Respostas não fornecidas ou formato inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            $feedbackModel = new Feedback();
            
            // Verificar se feedback existe e está publicado
            $feedback = $feedbackModel->buscarPorId($feedbackId);
            if (!$feedback) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            if ($feedback['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Feedback não está disponível'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar permissão por operador
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            $operadoresIds = array();
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = array((int)$cliente['operador_id']);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Verificar acesso - SOMENTE se o feedback e usuário tem operadores definidos
            // Super Admin tem acesso total
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $temAcesso = PermissionMiddleware::isSuperAdmin();
            
            if (!$temAcesso && !empty($operadoresIds) && isset($feedback['operadores_ids']) && is_array($feedback['operadores_ids']) && !empty($feedback['operadores_ids'])) {
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $feedback['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
            }
            
            if (!$temAcesso && !PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este feedback não está disponível para seu operador'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se já respondeu
            $respostaExistente = $feedbackModel->buscarRespostaUsuario($feedbackId, $usuarioId);
            if ($respostaExistente) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você já respondeu este feedback'
                ]));
                return $response->withStatus(409)->withHeader('Content-Type', 'application/json');
            }
            
            // Buscar perguntas para validar
            $perguntas = $feedbackModel->buscarPerguntas($feedbackId);
            
            // Validar perguntas obrigatórias (Bug Fix 2)
            foreach ($perguntas as $pergunta) {
                if ($pergunta['obrigatoria'] == 1) {
                    $perguntaId = (string)$pergunta['id'];
                    
                    // Verificar se a resposta existe e é válida
                    $respostaInvalida = false;
                    
                    if (!isset($body['respostas'][$perguntaId])) {
                        $respostaInvalida = true;
                    } else {
                        $resposta = $body['respostas'][$perguntaId];
                        
                        // Validar tipo e valor baseado no tipo da pergunta
                        if ($resposta === null) {
                            $respostaInvalida = true;
                        } elseif (is_array($resposta)) {
                            // Arrays são permitidos apenas para selecao_multipla
                            if ($pergunta['tipo'] === 'selecao_multipla') {
                                if (empty($resposta)) {
                                    $respostaInvalida = true;
                                }
                            } else {
                                // Para outros tipos, array não é permitido
                                $respostaInvalida = true;
                            }
                        } elseif (is_string($resposta) && trim($resposta) === '') {
                            $respostaInvalida = true;
                        } elseif (!is_string($resposta) && !is_numeric($resposta) && !is_array($resposta)) {
                            // Rejeitar tipos inválidos (objetos, booleanos, etc)
                            $respostaInvalida = true;
                        }
                    }
                    
                    if ($respostaInvalida) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'A pergunta "' . $pergunta['pergunta'] . '" é obrigatória'
                        ]));
                        return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                    }
                }
            }
            
            // Gravar resposta
            $pdo = getDatabase();
            $sql = "INSERT INTO feedback_respostas (feedback_id, usuario_id, respostas, status, created_at, updated_at) 
                    VALUES (:feedback_id, :usuario_id, :respostas, 'concluido', NOW(), NOW())";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'feedback_id' => $feedbackId,
                'usuario_id' => $usuarioId,
                'respostas' => json_encode($body['respostas'])
            ]);
            
            $respostaId = $pdo->lastInsertId();
            
            // Atualizar contador de respostas do feedback
            $sqlUpdate = "UPDATE feedback SET total_respostas = total_respostas + 1 WHERE id = :id";
            $stmtUpdate = $pdo->prepare($sqlUpdate);
            $stmtUpdate->execute(['id' => $feedbackId]);
            
            // Aplicar pontos automaticamente após resposta
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            $pontos = [];
            
            // Moedas (ouro e prata)
            // recompensa_moeda_ouro → estrela (ouro na API)
            // recompensa_moeda_prata → diamante (diamante na API)
            if (isset($feedback['recompensa_moeda_ouro']) && $feedback['recompensa_moeda_ouro'] > 0) {
                $pontos['estrela'] = (int)$feedback['recompensa_moeda_ouro'];
            }
            if (isset($feedback['recompensa_moeda_prata']) && $feedback['recompensa_moeda_prata'] > 0) {
                $pontos['diamante'] = (int)$feedback['recompensa_moeda_prata'];
            }
            
            // XP da configuração (substituir o campo experiencia do feedback)
            require_once __DIR__ . '/../models/XpGainRule.php';
            $xpGainRuleModel = new XpGainRule();
            $xpAmount = $xpGainRuleModel->buscarXpPorAtividade('Envio de Feedback');
            if ($xpAmount > 0) {
                $pontos['pontuacao'] = $xpAmount;
            }
            
            if (!empty($pontos)) {
                PontosHelper::aplicarPontos($usuarioId, $usuarioTipo, $pontos, [
                    'categoria' => 'feedback',
                    'titulo' => 'Resposta ao Feedback',
                    'descricao' => 'Pontos recebidos por responder ao feedback: ' . ($feedback['nome'] ?? 'Feedback #' . $feedbackId),
                    'referencia' => 'feedback_resposta_' . $respostaId
                ]);
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Respostas enviadas com sucesso',
                'data' => [
                    'resposta_id' => (int)$respostaId,
                    'feedback_id' => $feedbackId,
                    'usuario_id' => $usuarioId
                ]
            ]));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao gravar respostas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao gravar respostas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Exporta respostas do feedback para TXT (formato estético e organizado)
     */
    public function exportarRespostas($request, $response, $args)
    {
        try {
            $feedbackId = (int)$args['id'];
            $queryParams = $request->getQueryParams();
            
            // Aplicar mesmos filtros do método show
            $filtrosRespostas = [
                'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
                'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
                'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
            ];
            $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
            
            $feedbackModel = new Feedback();
            
            // Buscar todas as respostas (sem paginação para exportação)
            $respostas = $feedbackModel->buscarRespostas($feedbackId, 1, 10000, $filtrosRespostas);
            
            // Buscar perguntas para incluir no cabeçalho
            $perguntas = $feedbackModel->buscarPerguntas($feedbackId);
            
            // Buscar informações do feedback
            $feedbackInfo = $feedbackModel->buscarPorId($feedbackId);
            
            // Criar conteúdo TXT formatado
            $txtContent = '';
            
            // Cabeçalho do documento
            $txtContent .= str_repeat('=', 80) . "\n";
            $txtContent .= "EXPORTAÇÃO DE RESPOSTAS - FEEDBACK\n";
            $txtContent .= str_repeat('=', 80) . "\n\n";
            
            if ($feedbackInfo) {
                $txtContent .= "Título do Feedback: " . ($feedbackInfo['nome'] ?? 'N/A') . "\n";
                $txtContent .= "Data de Exportação: " . date('d/m/Y H:i:s') . "\n";
                $txtContent .= "Total de Respostas: " . count($respostas['dados']) . "\n";
                $txtContent .= "\n";
            }
            
            // Processar cada resposta
            $numeroResposta = 1;
            foreach ($respostas['dados'] as $resposta) {
                // Separador entre respostas
                $txtContent .= str_repeat('=', 80) . "\n";
                $txtContent .= "RESPOSTA #" . $numeroResposta . "\n";
                $txtContent .= str_repeat('=', 80) . "\n\n";
                
                // Informações gerais da resposta
                $txtContent .= "INFORMAÇÕES GERAIS:\n";
                $txtContent .= str_repeat('-', 80) . "\n";
                $txtContent .= "ID: " . $resposta['id'] . "\n";
                $txtContent .= "Usuário: " . ($resposta['usuario_nome'] ?? 'N/A') . "\n";
                $txtContent .= "Operador: " . ($resposta['operador_nome'] ?? 'N/A') . "\n";
                $txtContent .= "Status: " . ucfirst($resposta['status'] ?? 'N/A') . "\n";
                $txtContent .= "Data de Envio: " . date('d/m/Y H:i', strtotime($resposta['created_at'])) . "\n";
                $txtContent .= "\n";
                
                // Perguntas e Respostas
                $txtContent .= "PERGUNTAS E RESPOSTAS:\n";
                $txtContent .= str_repeat('-', 80) . "\n";
                
                $respostasJson = is_array($resposta['respostas']) ? $resposta['respostas'] : [];
                
                foreach ($perguntas as $index => $pergunta) {
                    $perguntaId = $pergunta['id'];
                    $respostaPergunta = $respostasJson[$perguntaId] ?? $respostasJson[strval($perguntaId)] ?? null;
                    
                    // Número da pergunta
                    $txtContent .= "\n[" . ($index + 1) . "] ";
                    
                    // Pergunta
                    $txtContent .= "Pergunta: " . $pergunta['pergunta'] . "\n";
                    
                    // Tipo da pergunta
                    $tipoPergunta = '';
                    switch($pergunta['tipo']) {
                        case 'selecao_unica':
                            $tipoPergunta = 'Seleção Única';
                            break;
                        case 'selecao_multipla':
                            $tipoPergunta = 'Seleção Múltipla';
                            break;
                        case 'texto':
                            $tipoPergunta = 'Texto';
                            break;
                        case 'texto_longo':
                            $tipoPergunta = 'Texto Longo';
                            break;
                        case 'avaliacao_qualidade':
                            $tipoPergunta = 'Avaliação de Qualidade';
                            break;
                        case 'avaliacao_dificuldade':
                            $tipoPergunta = 'Avaliação de Dificuldade';
                            break;
                        default:
                            $tipoPergunta = ucfirst(str_replace('_', ' ', $pergunta['tipo']));
                    }
                    $txtContent .= "    Tipo: " . $tipoPergunta . "\n";
                    
                    // Resposta formatada
                    if ($respostaPergunta !== null && $respostaPergunta !== '') {
                        // Formatar resposta de acordo com o tipo
                        $respostaFormatada = '';
                        
                        if ($pergunta['tipo'] === 'selecao_unica' || $pergunta['tipo'] === 'selecao_multipla') {
                            // Respostas vêm como textos das opções
                            if (is_array($respostaPergunta)) {
                                $respostaFormatada = implode(', ', $respostaPergunta);
                            } else {
                                $respostaFormatada = (string)$respostaPergunta;
                            }
                        } elseif ($pergunta['tipo'] === 'avaliacao_qualidade' || $pergunta['tipo'] === 'avaliacao_dificuldade') {
                            // Avaliações vêm como números
                            $respostaFormatada = (string)(int)$respostaPergunta;
                            if ($pergunta['tipo'] === 'avaliacao_qualidade') {
                                $respostaFormatada .= ' (Avaliação de Qualidade)';
                            } else {
                                $respostaFormatada .= ' (Avaliação de Dificuldade)';
                            }
                        } elseif ($pergunta['tipo'] === 'texto_longo') {
                            // Texto longo - manter quebras de linha
                            if (is_array($respostaPergunta)) {
                                $respostaFormatada = implode("\n", $respostaPergunta);
                            } else {
                                $respostaFormatada = (string)$respostaPergunta;
                            }
                        } else {
                            // Texto simples
                            if (is_array($respostaPergunta)) {
                                $respostaFormatada = implode(' ', $respostaPergunta);
                            } else {
                                $respostaFormatada = (string)$respostaPergunta;
                            }
                        }
                        
                        // Quebrar resposta longa em múltiplas linhas se necessário
                        $larguraMaxima = 70;
                        $linhasResposta = wordwrap($respostaFormatada, $larguraMaxima, "\n", true);
                        $linhasRespostaArray = explode("\n", $linhasResposta);
                        
                        $txtContent .= "    Resposta: " . $linhasRespostaArray[0] . "\n";
                        for ($i = 1; $i < count($linhasRespostaArray); $i++) {
                            $txtContent .= "              " . $linhasRespostaArray[$i] . "\n";
                        }
                    } else {
                        $txtContent .= "    Resposta: (Sem resposta)\n";
                    }
                }
                
                $txtContent .= "\n";
                $txtContent .= str_repeat('=', 80) . "\n\n";
                
                $numeroResposta++;
            }
            
            // Rodapé
            $txtContent .= "\n";
            $txtContent .= str_repeat('=', 80) . "\n";
            $txtContent .= "Fim da Exportação\n";
            $txtContent .= str_repeat('=', 80) . "\n";
            
            // Definir headers para download
            $response = $response->withHeader('Content-Type', 'text/plain; charset=utf-8');
            $response = $response->withHeader('Content-Disposition', 'attachment; filename="respostas_feedback_' . $feedbackId . '_' . date('Y-m-d') . '.txt"');
            $response = $response->withHeader('Content-Transfer-Encoding', 'binary');
            
            // Adicionar BOM para UTF-8
            $response->getBody()->write("\xEF\xBB\xBF" . $txtContent);
            
            return $response;
            
        } catch (Exception $e) {
            error_log('Erro ao exportar respostas: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao exportar respostas: ' . $e->getMessage()
                ]));
        }
    }
    
    /**
     * Retorna dados do relatório de um feedback
     * GET /dashboard/api/feedback/{id}/relatorio
     */
    public function getRelatorio($request, $response, $args)
    {
        try {
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            $feedbackId = (int)$args['id'];
            $feedbackModel = new Feedback();
            $nivelAcesso = PermissionMiddleware::getNivelRelatorio();
            
            // Buscar todas as respostas (sem paginação)
            $respostas = $feedbackModel->buscarRespostas($feedbackId, 1, 10000, []);
            
            // Se for nível 2 (Admin Operador), filtrar dados apenas dos usuários da operadora
            if ($nivelAcesso === 2) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                if (!empty($operadoresIds)) {
                    // Filtrar respostas apenas dos usuários (operadores e colaboradores) da operadora
                    $respostasFiltradas = [];
                    foreach ($respostas['dados'] as $resposta) {
                        $operadorId = (int)($resposta['operador_id'] ?? 0);
                        $permissaoSlug = $resposta['permissao_slug'] ?? '';
                        
                        // Admin Operador pode ver respostas de operadores e colaboradores da sua operadora
                        if (in_array($operadorId, $operadoresIds) && 
                            in_array($permissaoSlug, ['operador', 'colaborador'])) {
                            $respostasFiltradas[] = $resposta;
                        }
                    }
                    
                    $respostas['dados'] = $respostasFiltradas;
                    $respostas['total'] = count($respostasFiltradas);
                } else {
                    // Se não tem operadoras, não pode ver ninguém
                    $respostas['dados'] = [];
                    $respostas['total'] = 0;
                }
            }
            // Se for nível 3 (Operador), filtrar dados apenas dos colaboradores da operadora
            elseif ($nivelAcesso === 3) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                if (!empty($operadoresIds)) {
                    // Filtrar respostas apenas dos colaboradores da operadora
                    $respostasFiltradas = [];
                    foreach ($respostas['dados'] as $resposta) {
                        $operadorId = (int)($resposta['operador_id'] ?? 0);
                        $permissaoSlug = $resposta['permissao_slug'] ?? '';
                        
                        if (in_array($operadorId, $operadoresIds) && $permissaoSlug === 'colaborador') {
                            $respostasFiltradas[] = $resposta;
                        }
                    }
                    
                    $respostas['dados'] = $respostasFiltradas;
                    $respostas['total'] = count($respostasFiltradas);
                } else {
                    // Se não tem operadoras, não pode ver ninguém
                    $respostas['dados'] = [];
                    $respostas['total'] = 0;
                }
            }
            
            error_log('Relatório - Total de respostas encontradas: ' . $respostas['total']);
            error_log('Relatório - Número de respostas no array: ' . count($respostas['dados']));
            
            // Buscar perguntas
            $perguntas = $feedbackModel->buscarPerguntas($feedbackId);
            
            error_log('Relatório - Total de perguntas encontradas: ' . count($perguntas));
            
            // Processar dados
            $relatorio = [
                'total_respostas' => $respostas['total'],
                'perguntas' => [],
                'acesso_restrito' => ($nivelAcesso === 2 || $nivelAcesso === 3),
                'nivel_acesso' => $nivelAcesso
            ];
            
            foreach ($perguntas as $pergunta) {
                $perguntaDados = [
                    'total' => 0,
                    'opcoes' => [],
                    'avaliacoes' => [],
                    'respostas' => []
                ];
                
                // Processar respostas para esta pergunta
                foreach ($respostas['dados'] as $resposta) {
                    // O modelo já decodifica o JSON, mas vamos garantir que seja um array
                    $respostasJson = is_array($resposta['respostas']) ? $resposta['respostas'] : [];
                    
                    // Tentar buscar resposta por ID (número e string)
                    $respostaPergunta = null;
                    if (isset($respostasJson[$pergunta['id']])) {
                        $respostaPergunta = $respostasJson[$pergunta['id']];
                    } elseif (isset($respostasJson[strval($pergunta['id'])])) {
                        $respostaPergunta = $respostasJson[strval($pergunta['id'])];
                    } elseif (isset($respostasJson[(string)$pergunta['id']])) {
                        $respostaPergunta = $respostasJson[(string)$pergunta['id']];
                    }
                    
                    if ($respostaPergunta === null) continue;
                    
                    $perguntaDados['total']++;
                    
                    switch($pergunta['tipo']) {
                        case 'selecao_unica':
                        case 'selecao_multipla':
                            // As respostas vêm como textos das opções, não como IDs
                            $opcoesRespostas = is_array($respostaPergunta) ? $respostaPergunta : [$respostaPergunta];
                            
                            // Processar opções da pergunta para criar mapa texto -> ID
                            $opcoesPergunta = [];
                            if (!empty($pergunta['opcoes'])) {
                                if (is_string($pergunta['opcoes'])) {
                                    $opcoesPergunta = json_decode($pergunta['opcoes'], true) ?: [];
                                } elseif (is_array($pergunta['opcoes'])) {
                                    $opcoesPergunta = $pergunta['opcoes'];
                                }
                            }
                            
                            // Criar mapa de texto normalizado para ID da opção
                            $mapaTextoParaId = [];
                            foreach ($opcoesPergunta as $index => $opcao) {
                                $textoOpcao = is_array($opcao) ? ($opcao['texto'] ?? '') : (string)$opcao;
                                $opcaoId = is_array($opcao) ? ($opcao['id'] ?? ($index + 1)) : ($index + 1);
                                $textoNormalizado = mb_strtolower(trim($textoOpcao));
                                $mapaTextoParaId[$textoNormalizado] = $opcaoId;
                            }
                            
                            // Processar cada resposta e mapear para ID da opção
                            foreach ($opcoesRespostas as $respostaTexto) {
                                $textoNormalizado = mb_strtolower(trim((string)$respostaTexto));
                                
                                // Tentar encontrar o ID da opção pelo texto
                                if (isset($mapaTextoParaId[$textoNormalizado])) {
                                    $opcaoId = $mapaTextoParaId[$textoNormalizado];
                                    if (!isset($perguntaDados['opcoes'][$opcaoId])) {
                                        $perguntaDados['opcoes'][$opcaoId] = 0;
                                    }
                                    $perguntaDados['opcoes'][$opcaoId]++;
                                } else {
                                    // Se não encontrou por texto, tentar como ID numérico (fallback)
                                    $opcaoId = is_numeric($respostaTexto) ? (int)$respostaTexto : null;
                                    if ($opcaoId !== null) {
                                        if (!isset($perguntaDados['opcoes'][$opcaoId])) {
                                            $perguntaDados['opcoes'][$opcaoId] = 0;
                                        }
                                        $perguntaDados['opcoes'][$opcaoId]++;
                                    }
                                }
                            }
                            break;
                            
                        case 'avaliacao_qualidade':
                        case 'avaliacao_dificuldade':
                            $nota = (int)$respostaPergunta;
                            if ($nota >= 1 && $nota <= 5) {
                                if (!isset($perguntaDados['avaliacoes'][$nota])) {
                                    $perguntaDados['avaliacoes'][$nota] = 0;
                                }
                                $perguntaDados['avaliacoes'][$nota]++;
                            }
                            break;
                            
                        case 'texto':
                            $texto = is_array($respostaPergunta) ? implode(' ', $respostaPergunta) : (string)$respostaPergunta;
                            if (trim($texto) !== '') {
                                $perguntaDados['respostas'][] = $texto;
                            }
                            break;
                    }
                }
                
                $relatorio['perguntas'][$pergunta['id']] = $perguntaDados;
                
                error_log('Relatório - Pergunta ID ' . $pergunta['id'] . ' processada. Total: ' . $perguntaDados['total']);
            }
            
            error_log('Relatório - Total de perguntas processadas: ' . count($relatorio['perguntas']));
            
            return $response->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'data' => $relatorio
                ]));
                
        } catch (Exception $e) {
            error_log('Erro ao buscar relatório: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao buscar relatório: ' . $e->getMessage()
                ]));
        }
    }
    
    /**
     * Cria notificações para clientes quando um novo feedback é publicado
     * 
     * @param array $feedback Dados do feedback
     * @return void
     */
    private function criarNotificacoesNovoFeedback($feedback)
    {
        try {
            require_once __DIR__ . '/../models/Notificacao.php';
            require_once __DIR__ . '/../models/XpGainRule.php';
            
            $feedbackId = (int)$feedback['id'];
            $pdo = getDatabase();
            $nomeFeedback = $feedback['nome'] ?? 'Feedback #' . $feedbackId;
            
            // Verificar se já existe notificação para este feedback (evitar duplicatas)
            // Verifica notificações do mesmo tipo e com mensagem similar nas últimas 24 horas
            $sqlVerificar = "SELECT COUNT(*) as total FROM notificacoes 
                            WHERE tipo = 'feedback' 
                            AND mensagem LIKE :mensagem_like
                            AND data_criacao >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            $stmtVerificar = $pdo->prepare($sqlVerificar);
            $stmtVerificar->execute([
                'mensagem_like' => '%Novo feedback disponível: ' . $nomeFeedback . '%'
            ]);
            $resultado = $stmtVerificar->fetch(PDO::FETCH_ASSOC);
            
            if ($resultado && (int)$resultado['total'] > 0) {
                error_log("⚠️ Notificação para feedback #{$feedbackId} ({$nomeFeedback}) já foi criada recentemente. Pulando criação.");
                return;
            }
            
            // Buscar XP configurada para feedback
            $xpGainRuleModel = new XpGainRule();
            $xpAmount = $xpGainRuleModel->buscarXpPorAtividade('Envio de Feedback');
            
            // Calcular total de pontos (moedas + XP) - valores fixos
            $totalPontos = $xpAmount;
            if (isset($feedback['recompensa_moeda_ouro']) && $feedback['recompensa_moeda_ouro'] > 0) {
                $totalPontos += (int)$feedback['recompensa_moeda_ouro'];
            }
            if (isset($feedback['recompensa_moeda_prata']) && $feedback['recompensa_moeda_prata'] > 0) {
                $totalPontos += (int)$feedback['recompensa_moeda_prata'];
            }
            
            $mensagem = 'Novo feedback disponível: ' . $nomeFeedback . '. Aproveite para ganhar +' . $totalPontos . ' Pontos';
            
            // Buscar operadores do feedback
            $operadoresIds = [];
            if (!empty($feedback['operadores_ids']) && is_array($feedback['operadores_ids'])) {
                $operadoresIds = $feedback['operadores_ids'];
            } elseif (!empty($feedback['operadores'])) {
                $operadoresIds = is_array($feedback['operadores']) ? $feedback['operadores'] : json_decode($feedback['operadores'], true);
            }
            
            if (empty($operadoresIds)) {
                // Se não tem operadores específicos, enviar para todos os clientes
                $sql = "SELECT id, operador_id FROM aplicacao WHERE excluido_em IS NULL AND operador_id IS NOT NULL";
                $stmt = $pdo->prepare($sql);
                $stmt->execute();
                $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                // Buscar clientes dos operadores específicos
                $placeholders = implode(',', array_fill(0, count($operadoresIds), '?'));
                $sql = "SELECT id, operador_id FROM aplicacao WHERE excluido_em IS NULL AND operador_id IN ($placeholders)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($operadoresIds);
                $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            
            // Criar notificação para cada cliente
            $notificacaoModel = new Notificacao();
            $notificacoesCriadas = 0;
            foreach ($clientes as $cliente) {
                $notificacaoModel->criar((int)$cliente['id'], (int)$cliente['operador_id'], array(
                    'titulo' => 'Novo Feedback Disponível',
                    'mensagem' => $mensagem,
                    'tipo' => 'feedback',
                    'icone' => 'feedback',
                    'prioridade' => 'media'
                ));
                $notificacoesCriadas++;
            }

            error_log("✅ Notificações criadas para {$notificacoesCriadas} clientes sobre novo feedback: {$nomeFeedback} (ID: {$feedbackId})");

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                $idsClientes = array_map(fn($c) => (int)$c['id'], $clientes);
                NotificacaoHelper::publicarEvento('content.feedback_published', array(
                    'entidade_tipo' => 'feedback',
                    'entidade_id' => $feedbackId,
                    'conteudo_nome' => $nomeFeedback,
                    'pontos_estimados' => $totalPontos,
                    'dedup_key' => 'feedback_published:' . $feedbackId,
                    'cta_url' => '/feedback/' . $feedbackId,
                ), $idsClientes);
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper feedback_published: ' . $e->getMessage());
            }

        } catch (Exception $e) {
            error_log('⚠️ Erro ao criar notificações de novo feedback: ' . $e->getMessage());
        }
    }
}
