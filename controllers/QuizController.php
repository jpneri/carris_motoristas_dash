<?php
/**
 * Controller de Quiz
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../models/Quiz.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/PontosHelper.php';
require_once __DIR__ . '/../helpers/UrlHelper.php';

class QuizController extends BaseController
{
    /**
     * Exibe a página de quiz
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        $quizModel = new Quiz();
        
        // Obter parâmetros de filtro e paginação
        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 10);
        
        $filtros = [
            'titulo' => $queryParams['titulo'] ?? '',
            'situacao' => $queryParams['situacao'] ?? '',
            'operadora' => $queryParams['operadora'] ?? '',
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
        
        $resultado = $quizModel->listar($filtros, $pagina, $porPagina);
        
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
        
        // Filtrar operadores_configurados também (usado no template)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        return $this->render($response, 'quiz.twig', [
            'title' => 'Quiz - Carris',
            'quizzes' => $resultado['dados'],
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
     * Exibe a página de detalhes do quiz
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
            return $response->withHeader('Location', '/quiz')->withStatus(302);
        }
        
        $quizModel = new Quiz();
        $quiz = $quizModel->buscarPorId($id);
        
        if (!$quiz) {
            // Redirecionar para listagem se quiz não encontrado
            return $response->withHeader('Location', '/quiz')->withStatus(302);
        }
        
        // Validação: OPERADOR ADMIN só pode ver quizzes dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $quizOperadoresIds = $quiz['operadores_ids'] ?? [];
            
            // Se o quiz não tem operadores definidos (null), não permitir acesso
            // Se o quiz tem operadores, verificar se há interseção com os operadores do admin
            if (empty($quizOperadoresIds) || empty(array_intersect($operadoresIds, $quizOperadoresIds))) {
                // Redirecionar para listagem se não tiver permissão
                return $response->withHeader('Location', '/quiz')->withStatus(302);
            }
        }
        
        // Buscar perguntas do quiz
        $perguntas = $quizModel->buscarPerguntas($id);
        
        // Buscar estatísticas básicas
        $estatisticas = $quizModel->buscarEstatisticas($id);
        
        // Buscar estatísticas do relatório
        $estatisticasRelatorio = $quizModel->buscarEstatisticasRelatorio($id);
        
        // Buscar desempenho por operador
        $desempenhoPorOperador = $quizModel->buscarDesempenhoPorOperador($id);
        
        // Buscar distribuição de notas para o relatório
        $distribuicaoNotas = $quizModel->buscarDistribuicaoNotas($id);
        
        // Buscar acerto por pergunta para o relatório
        $acertoPorPergunta = $quizModel->buscarAcertoPorPergunta($id);
        
        // Buscar respostas (primeira página)
        $queryParams = $request->getQueryParams();
        $paginaRespostas = (int)($queryParams['pagina_respostas'] ?? 1);
        $filtrosRespostas = [
            'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
            'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
            'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
        ];
        $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
        
        $respostas = $quizModel->buscarRespostas($id, $paginaRespostas, 10, $filtrosRespostas);
        
        // Buscar operadores para filtros
        $pdo = getDatabase();
        $sqlOperadores = "SELECT id, nome FROM operadores WHERE ativo = 1 ORDER BY nome ASC";
        $stmtOperadores = $pdo->query($sqlOperadores);
        $operadores = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
        
        // Filtrar operadores para admin-operador (só pode ver seus próprios operadores)
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadores = array_filter($operadores, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            // Reindexar array após filtro
            $operadores = array_values($operadores);
        }
        
        // Filtrar operadores_configurados também (usado no template)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        return $this->render($response, 'quiz_detail.twig', [
            'title' => 'Detalhes do Quiz - Carris',
            'quiz' => $quiz,
            'operadores_configurados' => $operadoresConfigurados,
            'perguntas' => $perguntas,
            'estatisticas' => $estatisticas,
            'estatisticas_relatorio' => $estatisticasRelatorio,
            'desempenho_por_operador' => $desempenhoPorOperador,
            'distribuicao_notas' => $distribuicaoNotas,
            'acerto_por_pergunta' => $acertoPorPergunta,
            'respostas' => $respostas,
            'operadores' => $operadores,
            'filtros_respostas' => $filtrosRespostas
        ]);
    }

    /**
     * Lista todos os quizzes com dados básicos (JSON)
     * GET /api/quiz
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function list($request, $response, $args)
    {
        try {
            $quizModel = new Quiz();
            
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
            
            // Buscar quizzes filtrados
            $resultado = $quizModel->listar($filtros, $pagina, $porPagina);
            
            // Buscar quais quizzes o usuário já respondeu
            $quizzesRespondidos = array();
            if (!empty($resultado['dados'])) {
                $quizIds = array_column($resultado['dados'], 'id');
                if (!empty($quizIds)) {
                    $pdo = getDatabase();
                    $placeholders = implode(',', array_fill(0, count($quizIds), '?'));
                    $sqlRespondidos = "SELECT DISTINCT quiz_id FROM quiz_respostas 
                                       WHERE quiz_id IN ($placeholders) AND usuario_id = ?";
                    $stmtRespondidos = $pdo->prepare($sqlRespondidos);
                    $stmtRespondidos->execute(array_merge($quizIds, [$usuarioId]));
                    $quizzesRespondidos = array_column($stmtRespondidos->fetchAll(PDO::FETCH_ASSOC), 'quiz_id');
                }
            }
            
            // Retornar apenas dados básicos
            $dadosBasicos = array();
            foreach ($resultado['dados'] as $quiz) {
                // Garantir que os campos de recompensa sempre existam
                $recompensaOuro = isset($quiz['recompensa_moeda_ouro']) && $quiz['recompensa_moeda_ouro'] !== null 
                    ? (int)$quiz['recompensa_moeda_ouro'] 
                    : 0;
                $recompensaPrata = isset($quiz['recompensa_moeda_prata']) && $quiz['recompensa_moeda_prata'] !== null 
                    ? (int)$quiz['recompensa_moeda_prata'] 
                    : 0;
                
                // Se subtitulo estiver vazio, usar descricao como subtitulo
                $subtitulo = isset($quiz['subtitulo']) && trim($quiz['subtitulo']) !== '' 
                    ? $quiz['subtitulo'] 
                    : (isset($quiz['descricao']) && trim($quiz['descricao']) !== '' ? $quiz['descricao'] : null);
                
                // Processar imagem com URL completa
                $imagemUrl = null;
                if (!empty($quiz['imagem'])) {
                    $imagemUrl = UrlHelper::construirUrlCompleta($request, $quiz['imagem']);
                }
                
                $dadosBasicos[] = array(
                    'id' => $quiz['id'],
                    'titulo' => $quiz['titulo'],
                    'subtitulo' => $subtitulo,
                    'descricao' => isset($quiz['descricao']) ? $quiz['descricao'] : null,
                    'instrucoes' => isset($quiz['instrucoes']) && trim($quiz['instrucoes']) !== '' ? $quiz['instrucoes'] : null,
                    'imagem_url' => $imagemUrl,
                    'nivel' => $quiz['nivel'],
                    'situacao' => $quiz['situacao'],
                    'data_publicacao' => $quiz['data_publicacao'],
                    'data_expiracao' => $quiz['data_expiracao'],
                    'recompensa_moeda_ouro' => $recompensaOuro,
                    'recompensa_moeda_prata' => $recompensaPrata,
                    'respondido' => in_array($quiz['id'], $quizzesRespondidos)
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
            error_log('Erro ao listar quizzes: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao listar quizzes'
            )));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Retorna um quiz específico com dados completos (JSON)
     * GET /api/quiz/{id}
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
            $quizModel = new Quiz();
            $quiz = $quizModel->buscarPorId($id);
            
            if (!$quiz) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Quiz não encontrado'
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
                
                // Verificar se o quiz pertence a algum dos operadores do usuário (exceto Super Admin)
                require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
                $temAcesso = PermissionMiddleware::isSuperAdmin(); // Super Admin tem acesso total
                
                if (!$temAcesso && !empty($operadoresIds) && isset($quiz['operadores_ids']) && is_array($quiz['operadores_ids'])) {
                    foreach ($operadoresIds as $operadorId) {
                        if (in_array($operadorId, $quiz['operadores_ids'])) {
                            $temAcesso = true;
                            break;
                        }
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode(array(
                        'success' => false,
                        'message' => 'Acesso negado. Este quiz não pertence aos seus operadores.'
                    )));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
                }
            }
            // Se for dashboard, não verificar operadores (já tem controle via sessão)
            
            // Processar URL da imagem para URL completa
            if (!empty($quiz['imagem'])) {
                $quiz['imagem'] = UrlHelper::construirUrlCompleta($request, $quiz['imagem']);
            }
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => $quiz
            )));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao buscar quiz'
            )));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Cria um novo quiz (POST)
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
            // Prioridade 3: Tentar JSON
            else {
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
            
            // Validação de campos obrigatórios (removidos campos do anexo 1 que não serão mais inseridos)
            $camposObrigatorios = ['titulo', 'descricao', 'instrucoes', 'operadores', 'data_expiracao', 'situacao', 'limite_respostas', 'pontuacao_minima', 'valor_maximo_ganhar', 'moeda_tipo'];
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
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
            
            // Data de publicação é automática (data atual)
            $dados['data_publicacao'] = date('Y-m-d');
            
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data de expiração inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Validar que data_expiracao >= data_publicacao
            if (strtotime($dados['data_expiracao']) < strtotime($dados['data_publicacao'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Data de expiração deve ser maior ou igual à data de publicação'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Processar operadores (Tagify retorna como string separada por vírgula com IDs)
            $operadores = [];
            if (isset($dados['operadores'])) {
                if (is_string($dados['operadores']) && trim($dados['operadores']) !== '') {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operadores'])), 'is_numeric'));
                } elseif (is_array($dados['operadores']) && !empty($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                }
            }
            // Fallback para 'operador' (singular) - compatibilidade
            if (empty($operadores) && isset($dados['operador'])) {
                if (is_string($dados['operador']) && trim($dados['operador']) !== '') {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operador'])), 'is_numeric'));
                } elseif (is_array($dados['operador']) && !empty($dados['operador'])) {
                    $operadores = array_map('intval', array_filter($dados['operador'], 'is_numeric'));
                }
            }
            
            // Validar que pelo menos um operador foi selecionado
            if (empty($operadores)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Selecione pelo menos um operador'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Validação: OPERADOR ADMIN só pode criar quiz para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode criar quiz para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Nível não é mais validado - sempre usa 'basico' como padrão no banco
            
            $situacoesValidas = ['rascunho', 'publicado', 'expirado', 'arquivado'];
            if (!in_array($dados['situacao'], $situacoesValidas)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Situação inválida'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Validar pontuacao_minima (mínimo de acerto requerido)
            if (isset($dados['pontuacao_minima'])) {
                $pontuacao = (int)$dados['pontuacao_minima'];
                if ($pontuacao < 0 || $pontuacao > 100) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Mínimo de acerto requerido deve estar entre 0 e 100'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
            }
            
            // Processar valor máximo a ganhar e moeda tipo
            // Se moeda_tipo for 'ouro', valor vai em recompensa_moeda_ouro
            // Se moeda_tipo for 'prata', valor vai em recompensa_moeda_prata
            $recompensaMoedaOuro = 0;
            $recompensaMoedaPrata = 0;
            $valorMaximoGanhar = isset($dados['valor_maximo_ganhar']) ? (int)$dados['valor_maximo_ganhar'] : 0;
            
            if (isset($dados['moeda_tipo'])) {
                if ($dados['moeda_tipo'] === 'ouro') {
                    $recompensaMoedaOuro = $valorMaximoGanhar;
                } elseif ($dados['moeda_tipo'] === 'prata') {
                    $recompensaMoedaPrata = $valorMaximoGanhar;
                }
            }
            
            $quizModel = new Quiz();
            $situacaoCriacao = $dados['situacao'];
            $id = $quizModel->criar([
                'titulo' => trim($dados['titulo']),
                'descricao' => trim($dados['descricao']),
                'instrucoes' => isset($dados['instrucoes']) ? trim($dados['instrucoes']) : null,
                'imagem' => $imagem,
                'operadores' => $operadores,
                'nivel' => 'basico', // Valor padrão fixo (não mais enviado no formulário)
                'data_publicacao' => $dados['data_publicacao'], // Automático (data atual)
                'data_expiracao' => $dados['data_expiracao'],
                'max_tentativas' => isset($dados['limite_respostas']) ? (int)$dados['limite_respostas'] : 3,
                'pontuacao_minima' => isset($dados['pontuacao_minima']) ? (int)$dados['pontuacao_minima'] : 70,
                'situacao' => $situacaoCriacao,
                'experiencia' => 0, // Não mais enviado no formulário
                'recompensa_moeda_ouro' => $recompensaMoedaOuro,
                'recompensa_moeda_prata' => $recompensaMoedaPrata
            ]);
            
            // Se foi criado como publicado, criar notificações
            if ($situacaoCriacao === 'publicado') {
                $quiz = $quizModel->buscarPorId($id);
                if ($quiz) {
                    $this->criarNotificacoesNovoQuiz($quiz);
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Quiz criado com sucesso',
                'id' => $id
            ]));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro no banco de dados ao criar quiz'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        } catch (Exception $e) {
            error_log('Erro ao criar quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar quiz: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Atualiza um quiz existente (POST)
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
            $dados = [];
            
            // Prioridade 1: $_POST (sempre funciona com multipart/form-data em POST)
            if (!empty($_POST)) {
                $dados = $_POST;
            }
            // Prioridade 2: getParsedBody
            elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            }
            // Prioridade 3: Tentar JSON
            else {
                $body = (string)$request->getBody();
                if (!empty($body)) {
                    $json = json_decode($body, true);
                    if (json_last_error() === JSON_ERROR_NONE && !empty($json)) {
                        $dados = $json;
                    }
                }
            }
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Validação de campos obrigatórios (removidos: nivel, experiencia, recompensa_moeda_ouro, recompensa_moeda_prata - não são mais enviados no formulário)
            $camposObrigatorios = ['titulo', 'descricao', 'instrucoes', 'operadores', 'data_expiracao', 'situacao'];
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
                if (empty($dados[$campo]) && $dados[$campo] !== '0' && $dados[$campo] !== 0) {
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
            
            // Validar formato de datas
            if (!empty($dados['data_publicacao'])) {
                $dataPublicacao = $this->validarData($dados['data_publicacao']);
                if (!$dataPublicacao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data de publicação inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
                $dados['data_publicacao'] = $dataPublicacao;
            }
            
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data de expiração inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Validar que data_expiracao >= data_publicacao
            if (strtotime($dados['data_expiracao']) < strtotime($dados['data_publicacao'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Data de expiração deve ser maior ou igual à data de publicação'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Processar operadores (Tagify retorna como string separada por vírgula com IDs)
            $operadores = [];
            if (isset($dados['operadores'])) {
                if (is_string($dados['operadores']) && trim($dados['operadores']) !== '') {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operadores'])), 'is_numeric'));
                } elseif (is_array($dados['operadores']) && !empty($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                }
            }
            // Fallback para 'operador' (singular) - compatibilidade
            if (empty($operadores) && isset($dados['operador'])) {
                if (is_string($dados['operador']) && trim($dados['operador']) !== '') {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operador'])), 'is_numeric'));
                } elseif (is_array($dados['operador']) && !empty($dados['operador'])) {
                    $operadores = array_map('intval', array_filter($dados['operador'], 'is_numeric'));
                }
            }
            
            // Validar que pelo menos um operador foi selecionado
            if (empty($operadores)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Selecione pelo menos um operador'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Validação: OPERADOR ADMIN só pode editar quiz para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode editar quiz para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Nível não é mais validado - sempre usa 'basico' como padrão no banco
            
            $situacoesValidas = ['rascunho', 'publicado', 'expirado', 'arquivado'];
            if (!in_array($dados['situacao'], $situacoesValidas)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Situação inválida'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Validar pontuacao_minima (mínimo de acerto requerido)
            if (isset($dados['pontuacao_minima'])) {
                $pontuacao = (int)$dados['pontuacao_minima'];
                if ($pontuacao < 0 || $pontuacao > 100) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Mínimo de acerto requerido deve estar entre 0 e 100'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                }
            }
            
            // Instanciar modelo
            $quizModel = new Quiz();
            
            // Buscar quiz atual
            $quizAtual = $quizModel->buscarPorId($id);
            if (!$quizAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se deve remover a imagem
            $removerImagem = !empty($dados['remover_imagem']) && $dados['remover_imagem'] === '1';
            
            // Processar upload de imagem se houver
            $uploadedFiles = $request->getUploadedFiles();
            
            // Verificar se há arquivo de imagem sendo enviado
            $temNovaImagem = false;
            if (!empty($uploadedFiles['imagem'])) {
                $uploadedFile = $uploadedFiles['imagem'];
                // Verificar se o arquivo foi realmente enviado (não é apenas um campo vazio)
                if ($uploadedFile->getError() === UPLOAD_ERR_OK && $uploadedFile->getSize() > 0) {
                    $temNovaImagem = true;
                }
            }
            
            if ($temNovaImagem) {
                // Se houver nova imagem, deletar a antiga
                if (!empty($quizAtual['imagem'])) {
                    $this->deletarImagem($quizAtual['imagem']);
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
                if (!empty($quizAtual['imagem'])) {
                    $this->deletarImagem($quizAtual['imagem']);
                }
                $dados['imagem'] = null;
            } else {
                // Se não houver nova imagem e não foi solicitado remover, NÃO atualizar o campo imagem
                // Remover do array de dados para manter o valor atual no banco
                unset($dados['imagem']);
            }
            
            // Remover flag do array de dados antes de salvar
            unset($dados['remover_imagem']);
            
            // Processar valor máximo a ganhar e moeda tipo (igual ao método store)
            $recompensaMoedaOuro = 0;
            $recompensaMoedaPrata = 0;
            $valorMaximoGanhar = isset($dados['valor_maximo_ganhar']) ? (int)$dados['valor_maximo_ganhar'] : 0;
            
            if (isset($dados['moeda_tipo'])) {
                if ($dados['moeda_tipo'] === 'ouro') {
                    $recompensaMoedaOuro = $valorMaximoGanhar;
                } elseif ($dados['moeda_tipo'] === 'prata') {
                    $recompensaMoedaPrata = $valorMaximoGanhar;
                }
            }
            
            // Limpar e validar dados
            $dados['titulo'] = trim($dados['titulo']);
            $dados['descricao'] = trim($dados['descricao']);
            $dados['instrucoes'] = isset($dados['instrucoes']) ? trim($dados['instrucoes']) : null;
            $dados['operadores'] = $operadores;
            $dados['max_tentativas'] = isset($dados['limite_respostas']) ? (int)$dados['limite_respostas'] : (int)($dados['max_tentativas'] ?? 3);
            $dados['pontuacao_minima'] = (int)($dados['pontuacao_minima'] ?? 70);
            $dados['experiencia'] = isset($dados['experiencia']) ? (int)$dados['experiencia'] : 0;
            $dados['recompensa_moeda_ouro'] = $recompensaMoedaOuro;
            $dados['recompensa_moeda_prata'] = $recompensaMoedaPrata;
            
            // Atualizar quiz
            $sucesso = $quizModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não encontrado ou erro ao atualizar'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Quiz atualizado com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar quiz: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Exclui um quiz (DELETE)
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
            $quizModel = new Quiz();
            
            // Buscar quiz antes de excluir
            $quiz = $quizModel->buscarPorId($id);
            if (!$quiz) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Deletar imagem do servidor se existir
            if (!empty($quiz['imagem'])) {
                $this->deletarImagem($quiz['imagem']);
            }
            
            // Fazer soft delete no banco
            $sucesso = $quizModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir quiz'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Quiz excluído com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir quiz: ' . $e->getMessage()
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
        $uploadDir = __DIR__ . '/../assets/images/quiz/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Gerar nome único SEMPRE como .jpg
        $nomeArquivo = uniqid('quiz_', true) . '.jpg';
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
        return 'assets/images/quiz/' . $nomeArquivo;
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
     * Cria uma nova pergunta para um quiz
     * POST /dashboard/api/quiz/{id}/pergunta
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function criarPergunta($request, $response, $args)
    {
        try {
            $quizId = (int)($args['id'] ?? 0);
            
            if ($quizId <= 0) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'ID do quiz inválido'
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
            
            if (empty($body['resposta_correta']) || trim($body['resposta_correta']) === '') {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'A resposta correta é obrigatória'
                    ]));
            }
            
            $quizModel = new Quiz();
            
            // Preparar dados
            $dados = [
                'pergunta' => trim($body['pergunta']),
                'descricao' => isset($body['descricao']) ? trim($body['descricao']) : null,
                'resposta_correta' => trim($body['resposta_correta']),
                'opcoes_erradas' => isset($body['opcoes_erradas']) && is_array($body['opcoes_erradas']) 
                    ? $body['opcoes_erradas'] 
                    : (isset($body['opcoes_erradas']) && !empty($body['opcoes_erradas']) 
                        ? [$body['opcoes_erradas']] 
                        : null),
                'obrigatoria' => isset($body['obrigatoria']) ? (int)$body['obrigatoria'] : 1
            ];
            
            // Criar pergunta
            $perguntaId = $quizModel->criarPergunta($quizId, $dados);
            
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
            
            return $response->withStatus($statusCode)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => $message
                ]));
        }
    }

    /**
     * Atualiza uma pergunta existente
     * PUT /dashboard/api/quiz/pergunta/{id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarPergunta($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['id'];
            
            $body = (string)$request->getBody();
            $dados = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE || empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Dados inválidos'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            $quizModel = new Quiz();
            $sucesso = $quizModel->atualizarPergunta($perguntaId, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar pergunta'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Pergunta atualizada com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar pergunta: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar pergunta: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Exclui uma pergunta
     * DELETE /dashboard/api/quiz/pergunta/{id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function excluirPergunta($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['id'];
            
            $quizModel = new Quiz();
            $sucesso = $quizModel->excluirPergunta($perguntaId);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir pergunta'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Pergunta excluída com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir pergunta: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir pergunta: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Busca resposta específica de um usuário
     * GET /dashboard/api/quiz/{id}/resposta/{usuario_id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function visualizarResposta($request, $response, $args)
    {
        try {
            $quizId = (int)$args['id'];
            $usuarioId = (int)$args['usuario_id'];
            $tentativa = !empty($args['tentativa']) ? (int)$args['tentativa'] : null;
            
            $quizModel = new Quiz();
            $resposta = $quizModel->buscarRespostaUsuario($quizId, $usuarioId, $tentativa);
            
            if (!$resposta) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Resposta não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Buscar perguntas do quiz para comparar respostas
            $perguntas = $quizModel->buscarPerguntas($quizId);
            
            // Processar respostas e marcar como corretas/erradas/puladas
            $respostasProcessadas = [];
            if (!empty($resposta['respostas']) && is_array($resposta['respostas'])) {
                foreach ($perguntas as $pergunta) {
                    $perguntaId = $pergunta['id'];
                    $respostaUsuario = $resposta['respostas'][$perguntaId] ?? null;
                    
                    // Verificar se a pergunta é obrigatória
                    $obrigatoria = isset($pergunta['obrigatoria']) ? (bool)$pergunta['obrigatoria'] : true;
                    
                    // Verificar se tem resposta
                    $temResposta = !empty($respostaUsuario) && trim($respostaUsuario) !== '';
                    
                    // Determinar status:
                    // - Se não tem resposta e não é obrigatória: pulada (null)
                    // - Se tem resposta: verificar se está correta
                    $correta = null; // null = pulada
                    if ($temResposta) {
                        $correta = trim(strtolower($respostaUsuario)) === trim(strtolower($pergunta['resposta_correta']));
                    } elseif ($obrigatoria) {
                        // Se é obrigatória e não tem resposta, é incorreta
                        $correta = false;
                    }
                    // Se não é obrigatória e não tem resposta, $correta permanece null (pulada)
                    
                    $respostasProcessadas[] = [
                        'pergunta_id' => $perguntaId,
                        'pergunta' => $pergunta['pergunta'],
                        'resposta_correta' => $pergunta['resposta_correta'],
                        'resposta_usuario' => $respostaUsuario,
                        'correta' => $correta,
                        'pulada' => ($correta === null && !$obrigatoria),
                        'obrigatoria' => $obrigatoria
                    ];
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'resposta' => $resposta,
                    'respostas_processadas' => $respostasProcessadas
                ]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar resposta: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar resposta: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Atualiza apenas o status de um quiz diretamente no banco de dados
     * POST /dashboard/api/quiz/{id}/status/direct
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
            
            // Buscar quiz atual para verificar status anterior
            $quizModel = new Quiz();
            $quiz = $quizModel->buscarPorId($id);
            $statusAnterior = $quiz ? $quiz['situacao'] : null;
            
            // Atualizar diretamente no banco de dados (usando situacao ao invés de status)
            $pdo = getDatabase();
            $sql = "UPDATE quiz SET situacao = :situacao WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $sucesso = $stmt->execute([
                'id' => $id,
                'situacao' => $novoStatus
            ]);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar status do quiz no banco de dados'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            // Se foi publicado (mudou de rascunho para publicado), criar notificações
            if ($novoStatus === 'publicado' && $statusAnterior === 'rascunho' && $quiz) {
                $this->criarNotificacoesNovoQuiz($quiz);
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Status atualizado com sucesso diretamente no banco de dados',
                'data' => ['status' => $novoStatus]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar status do quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar status: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Cria notificações para clientes quando um novo quiz é publicado
     * 
     * @param array $quiz Dados do quiz
     * @return void
     */
    private function criarNotificacoesNovoQuiz($quiz)
    {
        try {
            require_once __DIR__ . '/../models/Notificacao.php';
            require_once __DIR__ . '/../models/XpGainRule.php';
            require_once __DIR__ . '/../models/Cliente.php';
            
            $quizId = (int)$quiz['id'];
            $pdo = getDatabase();
            $nomeQuiz = $quiz['titulo'] ?? 'Quiz #' . $quizId;
            
            // Verificar se já existe notificação para este quiz (evitar duplicatas)
            // Verifica notificações do mesmo tipo e com mensagem similar nas últimas 24 horas
            $sqlVerificar = "SELECT COUNT(*) as total FROM notificacoes 
                            WHERE tipo = 'quiz' 
                            AND mensagem LIKE :mensagem_like
                            AND data_criacao >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            $stmtVerificar = $pdo->prepare($sqlVerificar);
            $stmtVerificar->execute([
                'mensagem_like' => '%Novo quiz disponível: ' . $nomeQuiz . '%'
            ]);
            $resultado = $stmtVerificar->fetch(PDO::FETCH_ASSOC);
            
            if ($resultado && (int)$resultado['total'] > 0) {
                error_log("⚠️ Notificação para quiz #{$quizId} ({$nomeQuiz}) já foi criada recentemente. Pulando criação.");
                return;
            }
            
            // Buscar XP configurada para quiz
            $xpGainRuleModel = new XpGainRule();
            $xpAmount = $xpGainRuleModel->buscarXpPorAtividade('Envio de Quiz');
            
            // Calcular total de pontos MÁXIMO possível (valor máximo de moedas + XP)
            // Para quiz, as moedas são proporcionais ao percentual acertado,
            // então mostramos o valor máximo possível que pode ser ganho
            $totalPontos = $xpAmount;
            $valorMaximoMoedas = 0;
            
            if (isset($quiz['recompensa_moeda_ouro']) && $quiz['recompensa_moeda_ouro'] > 0) {
                $valorMaximoMoedas += (int)$quiz['recompensa_moeda_ouro'];
            }
            if (isset($quiz['recompensa_moeda_prata']) && $quiz['recompensa_moeda_prata'] > 0) {
                $valorMaximoMoedas += (int)$quiz['recompensa_moeda_prata'];
            }
            
            $totalPontos += $valorMaximoMoedas;
            
            // Indicar que é valor máximo possível (proporcional)
            $mensagem = 'Novo quiz disponível: ' . $nomeQuiz . '. Aproveite para ganhar até +' . $totalPontos . ' Pontos';
            
            // Buscar operadores do quiz
            $operadoresIds = [];
            if (!empty($quiz['operadores_ids']) && is_array($quiz['operadores_ids'])) {
                $operadoresIds = $quiz['operadores_ids'];
            } elseif (!empty($quiz['operadores'])) {
                $operadoresIds = is_array($quiz['operadores']) ? $quiz['operadores'] : json_decode($quiz['operadores'], true);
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
                    'titulo' => 'Novo Quiz Disponível',
                    'mensagem' => $mensagem,
                    'tipo' => 'quiz',
                    'icone' => 'quiz',
                    'prioridade' => 'media'
                ));
                $notificacoesCriadas++;
            }
            
            error_log("✅ Notificações criadas para {$notificacoesCriadas} clientes sobre novo quiz: {$nomeQuiz} (ID: {$quizId})");

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                $idsClientes = array_map(fn($c) => (int)$c['id'], $clientes);
                NotificacaoHelper::publicarEvento('content.quiz_published', array(
                    'entidade_tipo' => 'quiz',
                    'entidade_id' => $quizId,
                    'conteudo_nome' => $nomeQuiz,
                    'pontos_estimados' => $totalPontos,
                    'dedup_key' => 'quiz_published:' . $quizId,
                    'cta_url' => '/quiz/' . $quizId,
                ), $idsClientes);
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper quiz_published: ' . $e->getMessage());
            }

        } catch (Exception $e) {
            error_log('⚠️ Erro ao criar notificações de novo quiz: ' . $e->getMessage());
        }
    }

    /**
     * Exporta respostas de um quiz para arquivo TXT
     * GET /dashboard/api/quiz/{id}/respostas/exportar
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function exportarRespostas($request, $response, $args)
    {
        try {
            $quizId = (int)$args['id'];
            $queryParams = $request->getQueryParams();
            
            // Aplicar mesmos filtros do método detail
            $filtrosRespostas = [
                'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
                'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
                'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
            ];
            $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
            
            $quizModel = new Quiz();
            
            // Buscar todas as respostas (sem paginação para exportação)
            $respostas = $quizModel->buscarRespostas($quizId, 1, 10000, $filtrosRespostas);
            
            // Buscar perguntas para comparar respostas
            $perguntas = $quizModel->buscarPerguntas($quizId);
            
            // Buscar informações do quiz
            $quizInfo = $quizModel->buscarPorId($quizId);
            
            // Criar conteúdo TXT formatado
            $txtContent = '';
            
            // Cabeçalho do documento
            $txtContent .= str_repeat('=', 80) . "\n";
            $txtContent .= "EXPORTAÇÃO DE RESPOSTAS - QUIZ\n";
            $txtContent .= str_repeat('=', 80) . "\n\n";
            
            if ($quizInfo) {
                $txtContent .= "Título do Quiz: " . ($quizInfo['titulo'] ?? 'N/A') . "\n";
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
                $txtContent .= "Aproveitamento: " . ($resposta['aproveitamento'] ?? 0) . "%\n";
                $txtContent .= "Pontuação: " . ($resposta['pontuacao'] ?? 0) . "/100\n";
                $txtContent .= "Total de Perguntas: " . ($resposta['total_perguntas'] ?? 0) . "\n";
                $txtContent .= "Total de Corretas: " . ($resposta['total_corretas'] ?? 0) . "\n";
                $txtContent .= "Tentativa: " . ($resposta['tentativa'] ?? 1) . "\n";
                $txtContent .= "Status: " . ucfirst($resposta['status'] ?? 'N/A') . "\n";
                $txtContent .= "Data de Envio: " . date('d/m/Y H:i', strtotime($resposta['created_at'])) . "\n";
                $txtContent .= "\n";
                
                // Perguntas e Respostas com indicação de corretas/erradas
                $txtContent .= "PERGUNTAS E RESPOSTAS:\n";
                $txtContent .= str_repeat('-', 80) . "\n";
                
                $respostasJson = is_array($resposta['respostas']) ? $resposta['respostas'] : [];
                if (is_string($resposta['respostas'])) {
                    $respostasJson = json_decode($resposta['respostas'], true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $respostasJson = [];
                    }
                }
                
                foreach ($perguntas as $index => $pergunta) {
                    $perguntaId = $pergunta['id'];
                    $respostaUsuario = $respostasJson[$perguntaId] ?? $respostasJson[strval($perguntaId)] ?? null;
                    $respostaCorreta = trim(strtolower($pergunta['resposta_correta'] ?? ''));
                    $respostaUsuarioLower = $respostaUsuario ? trim(strtolower($respostaUsuario)) : '';
                    $isCorrect = !empty($respostaUsuarioLower) && $respostaUsuarioLower === $respostaCorreta;
                    
                    // Número da pergunta
                    $txtContent .= "\n[" . ($index + 1) . "] ";
                    
                    // Pergunta
                    $txtContent .= "Pergunta: " . $pergunta['pergunta'] . "\n";
                    
                    // Resposta do usuário
                    if ($respostaUsuario !== null && $respostaUsuario !== '') {
                        $txtContent .= "    Resposta do Usuário: " . $respostaUsuario . "\n";
                    } else {
                        $txtContent .= "    Resposta do Usuário: (Sem resposta)\n";
                    }
                    
                    // Resposta correta
                    $txtContent .= "    Resposta Correta: " . ($pergunta['resposta_correta'] ?? 'N/A') . "\n";
                    
                    // Status (Correta/Errada)
                    if ($isCorrect) {
                        $txtContent .= "    Status: ✓ CORRETA\n";
                    } else {
                        $txtContent .= "    Status: ✗ ERRADA\n";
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
            $response = $response->withHeader('Content-Disposition', 'attachment; filename="respostas_quiz_' . $quizId . '_' . date('Y-m-d') . '.txt"');
            $response = $response->withHeader('Content-Transfer-Encoding', 'binary');
            
            // Adicionar BOM para UTF-8
            $response->getBody()->write("\xEF\xBB\xBF" . $txtContent);
            
            return $response;
            
        } catch (Exception $e) {
            error_log('Erro ao exportar respostas do quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao exportar respostas: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Retorna as perguntas de um quiz (API)
     * GET /api/quiz/{id}/perguntas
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
            $quizModel = new Quiz();
            
            // Buscar quiz
            $quiz = $quizModel->buscarPorId($id);
            
            if (!$quiz) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se está publicado
            if ($quiz['situacao'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não está disponível'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar permissão por operador
            $usuarioId = $request->getAttribute('usuario_id');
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
            
            // Verificar acesso - SOMENTE se o quiz e usuário tem operadores definidos
            // Super Admin tem acesso total
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $temAcesso = PermissionMiddleware::isSuperAdmin();
            
            if (!$temAcesso && !empty($operadoresIds) && isset($quiz['operadores_ids']) && is_array($quiz['operadores_ids']) && !empty($quiz['operadores_ids'])) {
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $quiz['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
            }
            
            if (!$temAcesso && !PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este quiz não está disponível para seu operador'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Buscar perguntas (sem resposta_correta para não expor a resposta)
            $perguntas = $quizModel->buscarPerguntas($id);
            
            // Remover resposta_correta e embaralhar opcoes_erradas com a correta
            foreach ($perguntas as &$pergunta) {
                // Criar array com todas as opções
                $opcoes = $pergunta['opcoes_erradas'];
                $opcoes[] = $pergunta['resposta_correta'];
                
                // Embaralhar
                shuffle($opcoes);
                
                // Formatar como objeto com id e texto
                $opcoesFormatadas = [];
                foreach ($opcoes as $index => $opcao) {
                    $opcoesFormatadas[] = [
                        'id' => $index + 1,
                        'texto' => $opcao
                    ];
                }
                
                $pergunta['opcoes'] = $opcoesFormatadas;
                
                // Remover campos que não devem ser expostos
                unset($pergunta['resposta_correta']);
                unset($pergunta['opcoes_erradas']);
            }
            unset($pergunta);
            
            // Verificar se o usuário já respondeu este quiz
            $pdo = getDatabase();
            $sqlRespondido = "SELECT COUNT(*) as total FROM quiz_respostas 
                              WHERE quiz_id = :quiz_id AND usuario_id = :usuario_id";
            $stmtRespondido = $pdo->prepare($sqlRespondido);
            $stmtRespondido->execute([
                'quiz_id' => $id,
                'usuario_id' => $usuarioId
            ]);
            $respondido = (int)$stmtRespondido->fetch(PDO::FETCH_ASSOC)['total'] > 0;
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'quiz_id' => $quiz['id'],
                    'quiz_titulo' => $quiz['titulo'],
                    'instrucoes' => isset($quiz['instrucoes']) && trim($quiz['instrucoes']) !== '' ? $quiz['instrucoes'] : null,
                    'max_tentativas' => $quiz['max_tentativas'],
                    'pontuacao_minima' => $quiz['pontuacao_minima'],
                    'respondido' => $respondido,
                    'perguntas' => $perguntas
                ]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar perguntas do quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar perguntas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Recebe e grava respostas de um quiz (API)
     * POST /api/quiz/{id}/responder
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function responder($request, $response, $args)
    {
        try {
            $quizId = (int)$args['id'];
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
            
            $quizModel = new Quiz();
            
            // Verificar se quiz existe e está publicado
            $quiz = $quizModel->buscarPorId($quizId);
            if (!$quiz) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            if ($quiz['situacao'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Quiz não está disponível'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar permissão por operador (Bug Fix 1)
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
            
            // Verificar acesso - SOMENTE se o quiz e usuário tem operadores definidos
            // Super Admin tem acesso total
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $temAcesso = PermissionMiddleware::isSuperAdmin();
            
            if (!$temAcesso && !empty($operadoresIds) && isset($quiz['operadores_ids']) && is_array($quiz['operadores_ids']) && !empty($quiz['operadores_ids'])) {
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $quiz['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
            }
            
            if (!$temAcesso && !PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este quiz não está disponível para seu operador'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar quantas tentativas o usuário já fez
            $pdo = getDatabase();
            $sqlTentativas = "SELECT MAX(tentativa) as ultima_tentativa FROM quiz_respostas 
                              WHERE quiz_id = :quiz_id AND usuario_id = :usuario_id";
            $stmtTentativas = $pdo->prepare($sqlTentativas);
            $stmtTentativas->execute([
                'quiz_id' => $quizId,
                'usuario_id' => $usuarioId
            ]);
            $resultado = $stmtTentativas->fetch(PDO::FETCH_ASSOC);
            $ultimaTentativa = $resultado['ultima_tentativa'] ? (int)$resultado['ultima_tentativa'] : 0;
            $proximaTentativa = $ultimaTentativa + 1;
            
            // Verificar se ainda pode responder
            if ($proximaTentativa > $quiz['max_tentativas']) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você já atingiu o número máximo de tentativas (' . $quiz['max_tentativas'] . ')'
                ]));
                return $response->withStatus(409)->withHeader('Content-Type', 'application/json');
            }
            
            // Buscar perguntas para validar e calcular pontuação
            $perguntas = $quizModel->buscarPerguntas($quizId);
            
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
                        
                        // Validar tipo e valor
                        if ($resposta === null) {
                            $respostaInvalida = true;
                        } elseif (is_array($resposta)) {
                            // Arrays não são permitidos em quiz (apenas string)
                            $respostaInvalida = true;
                        } elseif (is_string($resposta) && trim($resposta) === '') {
                            $respostaInvalida = true;
                        } elseif (!is_string($resposta) && !is_numeric($resposta)) {
                            // Rejeitar tipos inválidos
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
            
            // Calcular pontuação (apenas perguntas obrigatórias contam)
            $totalPerguntas = 0;
            $totalCorretas = 0;
            
            foreach ($perguntas as $pergunta) {
                $perguntaId = (string)$pergunta['id'];
                $obrigatoria = isset($pergunta['obrigatoria']) ? (bool)$pergunta['obrigatoria'] : true;
                
                // Só contar perguntas obrigatórias para a nota
                if (!$obrigatoria) {
                    continue;
                }
                
                $totalPerguntas++;
                
                if (isset($body['respostas'][$perguntaId])) {
                    $respostaUsuario = trim($body['respostas'][$perguntaId]);
                    $respostaCorreta = trim($pergunta['resposta_correta']);
                    
                    // Comparação case-insensitive
                    if (strcasecmp($respostaUsuario, $respostaCorreta) === 0) {
                        $totalCorretas++;
                    }
                }
            }
            
            // Se não há perguntas obrigatórias respondidas, aproveitamento é null (será exibido como "-")
            $aproveitamento = $totalPerguntas > 0 ? ($totalCorretas / $totalPerguntas) * 100 : null;
            $pontuacao = $aproveitamento !== null ? round($aproveitamento) : null;
            
            // Gravar resposta
            $sql = "INSERT INTO quiz_respostas (
                        quiz_id, usuario_id, respostas, pontuacao, aproveitamento, 
                        total_perguntas, total_corretas, tentativa, status, 
                        created_at, updated_at
                    ) VALUES (
                        :quiz_id, :usuario_id, :respostas, :pontuacao, :aproveitamento,
                        :total_perguntas, :total_corretas, :tentativa, 'concluido',
                        NOW(), NOW()
                    )";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'quiz_id' => $quizId,
                'usuario_id' => $usuarioId,
                'respostas' => json_encode($body['respostas']),
                'pontuacao' => $pontuacao,
                'aproveitamento' => $aproveitamento,
                'total_perguntas' => $totalPerguntas,
                'total_corretas' => $totalCorretas,
                'tentativa' => $proximaTentativa
            ]);
            
            $respostaId = $pdo->lastInsertId();
            
            // Determinar se foi aprovado (atingiu o mínimo requerido)
            // Se atingir o mínimo, marca como respondido e pode receber moedas proporcionais
            $aprovado = $pontuacao !== null && $pontuacao >= $quiz['pontuacao_minima'];
            
            // Aplicar pontos automaticamente se atingiu o mínimo requerido
            // As moedas são proporcionais ao percentual acertado
            if ($aprovado && $pontuacao !== null) {
                $usuarioTipo = $request->getAttribute('usuario_tipo');
                $pontos = [];
                
                // Calcular moedas proporcionais ao percentual acertado
                // O valor_maximo_ganhar está armazenado em recompensa_moeda_ouro ou recompensa_moeda_prata
                // Fórmula: (percentual_acerto / 100) * valor_maximo
                $percentualAcerto = $pontuacao; // Já está em percentual (0-100)
                
                // Moedas proporcionais (ouro → estrela)
                // recompensa_moeda_ouro → estrela (ouro na API)
                if (isset($quiz['recompensa_moeda_ouro']) && $quiz['recompensa_moeda_ouro'] > 0) {
                    $valorMaximoOuro = (int)$quiz['recompensa_moeda_ouro'];
                    $valorProporcionalOuro = ($percentualAcerto / 100) * $valorMaximoOuro;
                    $pontos['estrela'] = (int)round($valorProporcionalOuro);
                }
                
                // Moedas proporcionais (prata → diamante)
                // recompensa_moeda_prata → diamante (diamante na API)
                if (isset($quiz['recompensa_moeda_prata']) && $quiz['recompensa_moeda_prata'] > 0) {
                    $valorMaximoPrata = (int)$quiz['recompensa_moeda_prata'];
                    $valorProporcionalPrata = ($percentualAcerto / 100) * $valorMaximoPrata;
                    $pontos['diamante'] = (int)round($valorProporcionalPrata);
                }
                
                // XP da configuração (substituir o campo experiencia do quiz)
                // XP não é proporcional, é fixo baseado na regra
                require_once __DIR__ . '/../models/XpGainRule.php';
                $xpGainRuleModel = new XpGainRule();
                $xpAmount = $xpGainRuleModel->buscarXpPorAtividade('Envio de Quiz');
                if ($xpAmount > 0) {
                    $pontos['pontuacao'] = $xpAmount;
                }
                
                if (!empty($pontos)) {
                    // Montar descrição com valores proporcionais recebidos
                    $descricaoMoedas = [];
                    if (isset($pontos['estrela']) && $pontos['estrela'] > 0) {
                        $descricaoMoedas[] = $pontos['estrela'] . ' estrela' . ($pontos['estrela'] > 1 ? 's' : '');
                    }
                    if (isset($pontos['diamante']) && $pontos['diamante'] > 0) {
                        $descricaoMoedas[] = $pontos['diamante'] . ' diamante' . ($pontos['diamante'] > 1 ? 's' : '');
                    }
                    if (isset($pontos['pontuacao']) && $pontos['pontuacao'] > 0) {
                        $descricaoMoedas[] = $pontos['pontuacao'] . ' XP';
                    }
                    
                    $descricao = 'Pontos recebidos por aprovação no quiz: ' . ($quiz['titulo'] ?? 'Quiz #' . $quizId) . 
                                 ' (Pontuação: ' . $pontuacao . '%)';
                    if (!empty($descricaoMoedas)) {
                        $descricao .= ' - Recebido: ' . implode(', ', $descricaoMoedas);
                    }
                    
                    PontosHelper::aplicarPontos($usuarioId, $usuarioTipo, $pontos, [
                        'categoria' => 'quiz',
                        'titulo' => 'Quiz Aprovado',
                        'descricao' => $descricao,
                        'referencia' => 'quiz_resposta_' . $respostaId
                    ]);
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Respostas enviadas com sucesso',
                'data' => [
                    'resposta_id' => (int)$respostaId,
                    'quiz_id' => $quizId,
                    'usuario_id' => $usuarioId,
                    'pontuacao' => $pontuacao,
                    'aproveitamento' => round($aproveitamento, 2),
                    'total_perguntas' => $totalPerguntas,
                    'total_corretas' => $totalCorretas,
                    'tentativa' => $proximaTentativa,
                    'aprovado' => $aprovado,
                    'pontuacao_minima' => $quiz['pontuacao_minima'],
                    'tentativas_restantes' => $quiz['max_tentativas'] - $proximaTentativa
                ]
            ]));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao gravar respostas do quiz: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao gravar respostas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
}