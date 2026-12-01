<?php
/**
 * Controller de Desafios
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../models/Desafio.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/PontosHelper.php';
require_once __DIR__ . '/../helpers/UrlHelper.php';

class DesafioController extends BaseController
{
    /**
     * Exibe a página de desafios
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        $desafioModel = new Desafio();
        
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
        
        $resultado = $desafioModel->listar($filtros, $pagina, $porPagina);
        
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
        
        return $this->render($response, 'desafio.twig', [
            'title' => 'Desafios - Carris',
            'desafios' => $resultado['dados'],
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
     * Exibe a página de detalhes do desafio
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
            return $response->withHeader('Location', '/desafio')->withStatus(302);
        }
        
        $desafioModel = new Desafio();
        $desafio = $desafioModel->buscarPorId($id);
        
        if (!$desafio) {
            // Redirecionar para listagem se desafio não encontrado
            return $response->withHeader('Location', '/desafio')->withStatus(302);
        }
        
        // Validação: OPERADOR ADMIN só pode ver desafios dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $desafioOperadoresIds = $desafio['operadores_ids'] ?? [];
            
            // Se o desafio não tem operadores definidos (null), não permitir acesso
            // Se o desafio tem operadores, verificar se há interseção com os operadores do admin
            if (empty($desafioOperadoresIds) || empty(array_intersect($operadoresIds, $desafioOperadoresIds))) {
                // Redirecionar para listagem se não tiver permissão
                return $response->withHeader('Location', '/desafio')->withStatus(302);
            }
        }
        
        // Buscar perguntas do desafio
        $perguntas = $desafioModel->buscarPerguntas($id);
        
        // Buscar estatísticas
        $estatisticas = $desafioModel->buscarEstatisticas($id);
        
        // Buscar respostas (primeira página)
        $queryParams = $request->getQueryParams();
        $paginaRespostas = (int)($queryParams['pagina_respostas'] ?? 1);
        $filtrosRespostas = [
            'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
            'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
            'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
        ];
        $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
        
        $respostas = $desafioModel->buscarRespostas($id, $paginaRespostas, 10, $filtrosRespostas);
        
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
        
        return $this->render($response, 'desafio_detail.twig', [
            'title' => 'Detalhes do Desafio - Carris',
            'desafio' => $desafio,
            'operadores_configurados' => $operadoresConfigurados,
            'perguntas' => $perguntas,
            'estatisticas' => $estatisticas,
            'respostas' => $respostas,
            'operadores' => $operadores,
            'filtros_respostas' => $filtrosRespostas
        ]);
    }

    /**
     * Lista todos os desafios com dados básicos (JSON)
     * GET /api/desafio
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function list($request, $response, $args)
    {
        try {
            $desafioModel = new Desafio();
            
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
            
            // Filtrar por operadores do usuário e status publicado (exceto Super Admin)
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $filtros = array();
            $filtros['status'] = 'publicado'; // Sempre retornar apenas desafios publicados
            
            // Super Admin não tem restrições
            if (!PermissionMiddleware::isSuperAdmin() && !empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
            
            // Buscar desafios filtrados
            $resultado = $desafioModel->listar($filtros, $pagina, $porPagina);
            
            // Buscar quais desafios o usuário já respondeu
            $desafiosRespondidos = array();
            if (!empty($resultado['dados'])) {
                $desafioIds = array_column($resultado['dados'], 'id');
                if (!empty($desafioIds)) {
                    $pdo = getDatabase();
                    $placeholders = implode(',', array_fill(0, count($desafioIds), '?'));
                    $sqlRespondidos = "SELECT DISTINCT desafio_id FROM desafio_respostas 
                                       WHERE desafio_id IN ($placeholders) AND usuario_id = ?";
                    $stmtRespondidos = $pdo->prepare($sqlRespondidos);
                    $stmtRespondidos->execute(array_merge($desafioIds, [$usuarioId]));
                    $desafiosRespondidos = array_column($stmtRespondidos->fetchAll(PDO::FETCH_ASSOC), 'desafio_id');
                }
            }
            
            // Retornar apenas dados básicos
            $dadosBasicos = array();
            foreach ($resultado['dados'] as $desafio) {
                // Garantir que os campos de recompensa sempre existam
                $recompensaOuro = isset($desafio['recompensa_moeda_ouro']) && $desafio['recompensa_moeda_ouro'] !== null 
                    ? (int)$desafio['recompensa_moeda_ouro'] 
                    : 0;
                $recompensaPrata = isset($desafio['recompensa_moeda_prata']) && $desafio['recompensa_moeda_prata'] !== null 
                    ? (int)$desafio['recompensa_moeda_prata'] 
                    : 0;
                
                // Se subtitulo estiver vazio, usar descricao como subtitulo
                $subtitulo = isset($desafio['subtitulo']) && trim($desafio['subtitulo']) !== '' 
                    ? $desafio['subtitulo'] 
                    : (isset($desafio['descricao']) && trim($desafio['descricao']) !== '' ? $desafio['descricao'] : null);
                
                // Processar imagem com URL completa
                $imagemUrl = null;
                if (!empty($desafio['imagem'])) {
                    $imagemUrl = UrlHelper::construirUrlCompleta($request, $desafio['imagem']);
                }
                
                // Processar tipo_quantidade_pessoas e is_grupo
                $tipoQuantidadePessoas = isset($desafio['tipo_quantidade_pessoas']) ? $desafio['tipo_quantidade_pessoas'] : 'Individual';
                $isGrupo = !empty($tipoQuantidadePessoas) && stripos($tipoQuantidadePessoas, 'grupo') === 0;
                
                $dadosBasicos[] = array(
                    'id' => $desafio['id'],
                    'nome' => $desafio['nome'],
                    'subtitulo' => $subtitulo,
                    'descricao' => isset($desafio['descricao']) ? $desafio['descricao'] : null,
                    'instrucoes' => isset($desafio['instrucoes']) && trim($desafio['instrucoes']) !== '' ? $desafio['instrucoes'] : null,
                    'imagem_url' => $imagemUrl,
                    'status' => $desafio['status'],
                    'data_expiracao' => $desafio['data_expiracao'],
                    'limite_respostas' => $desafio['limite_respostas'],
                    'recompensa_moeda_ouro' => $recompensaOuro,
                    'recompensa_moeda_prata' => $recompensaPrata,
                    'tipo_quantidade_pessoas' => $tipoQuantidadePessoas,
                    'is_grupo' => $isGrupo,
                    'respondido' => in_array($desafio['id'], $desafiosRespondidos)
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
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar desafios: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao listar desafios'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Retorna um desafio específico com dados completos (JSON)
     * GET /api/desafio/{id}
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
            $desafioModel = new Desafio();
            $desafio = $desafioModel->buscarPorId($id);
            
            if (!$desafio) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Desafio não encontrado'
                )));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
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
                
                // Verificar se o desafio pertence a algum dos operadores do usuário (exceto Super Admin)
                require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
                $temAcesso = PermissionMiddleware::isSuperAdmin(); // Super Admin tem acesso total
                
                if (!$temAcesso && !empty($operadoresIds) && isset($desafio['operadores_ids']) && is_array($desafio['operadores_ids'])) {
                    foreach ($operadoresIds as $operadorId) {
                        if (in_array($operadorId, $desafio['operadores_ids'])) {
                            $temAcesso = true;
                            break;
                        }
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode(array(
                        'success' => false,
                        'message' => 'Acesso negado. Este desafio não pertence aos seus operadores.'
                    )));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            // Se for dashboard, não verificar operadores (já tem controle via sessão)
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => $desafio
            )));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao buscar desafio'
            )));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Cria um novo desafio (POST)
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
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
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
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Validação de campos obrigatórios (removidos: tipo_quantidade_pessoas, nivel, experiencia, recompensa_moeda_ouro, recompensa_moeda_prata - não são mais enviados no formulário)
            $camposObrigatorios = ['nome', 'data_expiracao', 'limite_respostas', 'descricao', 'instrucoes', 'status', 'valor_max_ganhar', 'moeda_tipo', 'participantes'];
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
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Tipo e Nível não são mais validados - sempre usam valores padrão no banco
            
            // Validar formato de data
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Validar limite_respostas
            if (isset($dados['limite_respostas']) && (int)$dados['limite_respostas'] < 1) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Limite de respostas deve ser maior ou igual a 1'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar status
            $statusValidos = ['rascunho', 'publicado', 'expirado', 'arquivado'];
            if (!in_array($dados['status'], $statusValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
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
            
            // Validação: OPERADOR ADMIN só pode criar desafio para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode criar desafio para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Processar valor máximo a ganhar e moeda tipo
            // Se moeda_tipo for 'ouro', valor vai em recompensa_moeda_ouro
            // Se moeda_tipo for 'prata', valor vai em recompensa_moeda_prata
            // Se moeda_tipo for 'ouro_prata', valor vai em ambos
            $recompensaMoedaOuro = 0;
            $recompensaMoedaPrata = 0;
            $valorMaxGanhar = isset($dados['valor_max_ganhar']) ? (int)$dados['valor_max_ganhar'] : 0;
            $moedaTipo = $dados['moeda_tipo'] ?? 'ouro_prata';
            
            if ($moedaTipo === 'ouro') {
                $recompensaMoedaOuro = $valorMaxGanhar;
            } elseif ($moedaTipo === 'prata') {
                $recompensaMoedaPrata = $valorMaxGanhar;
            } elseif ($moedaTipo === 'ouro_prata') {
                $recompensaMoedaOuro = $valorMaxGanhar;
                $recompensaMoedaPrata = $valorMaxGanhar;
            }
            
            // Processar participantes (tipo_quantidade_pessoas baseado no número)
            $participantes = isset($dados['participantes']) ? (int)$dados['participantes'] : 1;
            $tipoQuantidadePessoas = 'Individual';
            if ($participantes == 2) {
                $tipoQuantidadePessoas = 'Grupo_2';
            } elseif ($participantes == 3) {
                $tipoQuantidadePessoas = 'Grupo_3';
            } elseif ($participantes == 4) {
                $tipoQuantidadePessoas = 'Grupo_4';
            } elseif ($participantes == 5) {
                $tipoQuantidadePessoas = 'Grupo_5';
            }
            
            $desafioModel = new Desafio();
            $statusCriacao = $dados['status'] ?? 'rascunho';
            $id = $desafioModel->criar([
                'nome' => trim($dados['nome']),
                'imagem' => $imagem,
                'data_expiracao' => $dados['data_expiracao'],
                'limite_respostas' => (int)$dados['limite_respostas'],
                'descricao' => trim($dados['descricao']),
                'instrucoes' => trim($dados['instrucoes']),
                'operadores' => $operadores,
                'status' => $statusCriacao,
                'tipo_quantidade_pessoas' => $tipoQuantidadePessoas,
                'nivel' => null, // Não mais enviado no formulário
                'tipo' => null, // Não mais enviado no formulário
                'experiencia' => 0, // Não mais enviado no formulário
                'recompensa_moeda_ouro' => $recompensaMoedaOuro,
                'recompensa_moeda_prata' => $recompensaMoedaPrata
            ]);
            
            // Se foi criado como publicado, criar notificações
            if ($statusCriacao === 'publicado') {
                $desafio = $desafioModel->buscarPorId($id);
                if ($desafio) {
                    $this->criarNotificacoesNovoDesafio($desafio);
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Desafio criado com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro no banco de dados ao criar desafio'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao criar desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar desafio: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza um desafio existente (POST)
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
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Instanciar modelo
            $desafioModel = new Desafio();
            
            // Buscar desafio atual ANTES de validar (precisa do status atual)
            $desafioAtual = $desafioModel->buscarPorId($id);
            if (!$desafioAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Usar status atual do desafio se não for enviado (campo não existe mais no formulário)
            if (!isset($dados['status']) || empty($dados['status'])) {
                $dados['status'] = $desafioAtual['status'] ?? 'rascunho';
            }
            
            // Validação de campos obrigatórios (removidos: status - usa o atual, tipo_quantidade_pessoas, nivel, experiencia, recompensa_moeda_ouro, recompensa_moeda_prata - não são mais enviados no formulário)
            $camposObrigatorios = ['nome', 'data_expiracao', 'limite_respostas', 'descricao', 'instrucoes', 'valor_max_ganhar', 'moeda_tipo', 'participantes'];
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
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar formato de data
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data inválido. Use dd/mm/yyyy ou yyyy-mm-dd'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Validar limite_respostas
            if (isset($dados['limite_respostas']) && (int)$dados['limite_respostas'] < 1) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Limite de respostas deve ser maior ou igual a 1'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar status (se foi enviado, deve ser válido)
            if (isset($dados['status'])) {
                $statusValidos = ['rascunho', 'publicado', 'expirado', 'arquivado'];
                if (!in_array($dados['status'], $statusValidos)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Status inválido'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Verificar se deve remover a imagem
            $removerImagem = !empty($dados['remover_imagem']) && $dados['remover_imagem'] === '1';
            
            // Processar upload de imagem se houver
            $uploadedFiles = $request->getUploadedFiles();
            if (!empty($uploadedFiles['imagem'])) {
                // Se houver nova imagem, deletar a antiga
                if (!empty($desafioAtual['imagem'])) {
                    $this->deletarImagem($desafioAtual['imagem']);
                }
                try {
                    $imagem = $this->processarUploadImagem($uploadedFiles['imagem']);
                    $dados['imagem'] = $imagem;
                } catch (Exception $e) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            } elseif ($removerImagem) {
                // Se foi solicitado remover a imagem, deletar do servidor e banco
                if (!empty($desafioAtual['imagem'])) {
                    $this->deletarImagem($desafioAtual['imagem']);
                }
                $dados['imagem'] = null;
            } else {
                // Se não houver nova imagem e não foi solicitado remover, manter a atual
                $dados['imagem'] = $desafioAtual['imagem'] ?? null;
            }
            
            // Remover flag do array de dados antes de salvar
            unset($dados['remover_imagem']);
            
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
            
            // Validação: OPERADOR ADMIN só pode editar desafio para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode editar desafio para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $dados['operadores'] = $operadores;
            
            // Limpar e validar dados
            $dados['nome'] = trim($dados['nome']);
            $dados['descricao'] = trim($dados['descricao']);
            $dados['instrucoes'] = trim($dados['instrucoes']);
            $dados['limite_respostas'] = (int)$dados['limite_respostas'];
            // Processar valor máximo a ganhar e moeda tipo
            $recompensaMoedaOuro = 0;
            $recompensaMoedaPrata = 0;
            $valorMaxGanhar = isset($dados['valor_max_ganhar']) ? (int)$dados['valor_max_ganhar'] : 0;
            $moedaTipo = $dados['moeda_tipo'] ?? 'ouro_prata';
            
            if ($moedaTipo === 'ouro') {
                $recompensaMoedaOuro = $valorMaxGanhar;
            } elseif ($moedaTipo === 'prata') {
                $recompensaMoedaPrata = $valorMaxGanhar;
            } elseif ($moedaTipo === 'ouro_prata') {
                $recompensaMoedaOuro = $valorMaxGanhar;
                $recompensaMoedaPrata = $valorMaxGanhar;
            }
            
            // Processar participantes (tipo_quantidade_pessoas baseado no número)
            $participantes = isset($dados['participantes']) ? (int)$dados['participantes'] : 1;
            $tipoQuantidadePessoas = 'Individual';
            if ($participantes == 2) {
                $tipoQuantidadePessoas = 'Grupo_2';
            } elseif ($participantes == 3) {
                $tipoQuantidadePessoas = 'Grupo_3';
            } elseif ($participantes == 4) {
                $tipoQuantidadePessoas = 'Grupo_4';
            } elseif ($participantes == 5) {
                $tipoQuantidadePessoas = 'Grupo_5';
            }
            
            $dados['tipo_quantidade_pessoas'] = $tipoQuantidadePessoas;
            $dados['nivel'] = null; // Não mais enviado no formulário
            $dados['tipo'] = null; // Não mais enviado no formulário
            $dados['experiencia'] = 0; // Não mais enviado no formulário
            $dados['recompensa_moeda_ouro'] = $recompensaMoedaOuro;
            $dados['recompensa_moeda_prata'] = $recompensaMoedaPrata;
            
            // Atualizar desafio
            $sucesso = $desafioModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não encontrado ou erro ao atualizar'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Desafio atualizado com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar desafio: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui um desafio (DELETE)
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
            $desafioModel = new Desafio();
            
            // Buscar desafio antes de excluir
            $desafio = $desafioModel->buscarPorId($id);
            if (!$desafio) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Deletar imagem do servidor se existir
            if (!empty($desafio['imagem'])) {
                $this->deletarImagem($desafio['imagem']);
            }
            
            // Fazer soft delete no banco
            $sucesso = $desafioModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir desafio'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Desafio excluído com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir desafio: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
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
        $uploadDir = __DIR__ . '/../assets/images/challenge/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Gerar nome único SEMPRE como .jpg
        $nomeArquivo = uniqid('challenge_', true) . '.jpg';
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
        return 'assets/images/challenge/' . $nomeArquivo;
    }

    /**
     * Processa upload de PDF
     * 
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @return string|null Caminho do arquivo ou null
     */
    private function processarUploadPdf($uploadedFile): ?string
    {
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return null;
        }
        
        // Validar tipo de arquivo
        $tipoArquivo = $uploadedFile->getClientMediaType();
        
        if ($tipoArquivo !== 'application/pdf') {
            throw new Exception('Tipo de arquivo não permitido. Apenas arquivos PDF são aceitos.');
        }
        
        // Validar tamanho (10MB)
        $tamanhoMaximo = 10 * 1024 * 1024; // 10MB em bytes
        if ($uploadedFile->getSize() > $tamanhoMaximo) {
            throw new Exception('O arquivo PDF deve ter no máximo 10MB');
        }
        
        // Criar diretório se não existir
        $uploadDir = __DIR__ . '/../assets/pdfs/desafio_perguntas/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Gerar nome único
        $extensao = pathinfo($uploadedFile->getClientFilename(), PATHINFO_EXTENSION);
        $nomeArquivo = uniqid('pergunta_', true) . '.' . $extensao;
        $caminhoCompleto = $uploadDir . $nomeArquivo;
        
        // Mover arquivo
        $uploadedFile->moveTo($caminhoCompleto);
        
        // Retornar caminho relativo
        return 'assets/pdfs/desafio_perguntas/' . $nomeArquivo;
    }

    /**
     * Extrai o ID da pergunta do nome do campo de upload
     * 
     * @param string $key Nome do campo
     * @param string|null $subKey Sub-chave (para arrays aninhados)
     * @return string ID da pergunta
     */
    private function extrairPerguntaId(string $key, ?string $subKey = null): string
    {
        // Tentar extrair do formato arquivos[pergunta_id] ou arquivo[pergunta_id]
        if (preg_match('/\[(\d+)\]/', $key, $matches)) {
            return $matches[1];
        }
        
        // Tentar extrair do formato arquivo_pergunta_{id} ou arquivo_{id}
        if (preg_match('/_(\d+)$/', $key, $matches)) {
            return $matches[1];
        }
        
        // Tentar usar subKey se fornecido
        if ($subKey !== null && preg_match('/^(\d+)$/', $subKey, $matches)) {
            return $matches[1];
        }
        
        // Fallback: usar o próprio key se for numérico
        if (preg_match('/^(\d+)$/', $key)) {
            return $key;
        }
        
        // Último fallback: retornar o key como está
        return $key;
    }

    /**
     * Processa um único arquivo e adiciona ao array de arquivos
     * 
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @param int $respostaId ID da resposta
     * @param string $perguntaId ID da pergunta
     * @param array &$arquivos Array de arquivos (passado por referência)
     * @return void
     */
    private function processarArquivoUnico($uploadedFile, int $respostaId, string $perguntaId, array &$arquivos): void
    {
        try {
            $caminhoArquivo = $this->processarUploadArquivoResposta($uploadedFile, $respostaId, $perguntaId);
            if ($caminhoArquivo) {
                if (!isset($arquivos[$perguntaId])) {
                    $arquivos[$perguntaId] = array();
                }
                // Sempre adicionar como array (suporta múltiplos arquivos por pergunta)
                if (is_array($arquivos[$perguntaId])) {
                    $arquivos[$perguntaId][] = $caminhoArquivo;
                } else {
                    // Se já existe como string, converter para array
                    $arquivos[$perguntaId] = array($arquivos[$perguntaId], $caminhoArquivo);
                }
            }
        } catch (Exception $e) {
            error_log('Erro ao processar arquivo: ' . $e->getMessage());
            // Continuar processando outros arquivos mesmo se um falhar
        }
    }

    /**
     * Processa upload de arquivos para respostas de desafio
     * 
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @param int $respostaId ID da resposta
     * @param string $perguntaId ID da pergunta (para organizar por pergunta)
     * @return string|null Caminho relativo do arquivo ou null
     */
    private function processarUploadArquivoResposta($uploadedFile, $respostaId, $perguntaId)
    {
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return null;
        }
        
        // Tipos de arquivo permitidos (MIME types)
        $tiposPermitidos = [
            // Documentos
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document', // .docx
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation', // .pptx
            'application/rtf',
            'text/plain',
            'text/csv',
            // Imagens
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/bmp',
            'image/svg+xml',
            // Outros
            'application/zip',
            'application/x-zip-compressed',
            'application/x-rar-compressed',
            'application/x-7z-compressed'
        ];
        
        // Extensões permitidas (fallback caso MIME type não seja confiável)
        $extensoesPermitidas = [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'rtf', 'txt', 'csv',
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg',
            'zip', 'rar', '7z'
        ];
        
        $tipoArquivo = $uploadedFile->getClientMediaType();
        $nomeArquivo = $uploadedFile->getClientFilename();
        $extensao = strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION));
        
        // Validar tipo de arquivo (MIME type ou extensão)
        $tipoValido = in_array($tipoArquivo, $tiposPermitidos) || in_array($extensao, $extensoesPermitidas);
        
        if (!$tipoValido) {
            throw new Exception('Tipo de arquivo não permitido. Tipos aceitos: PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, imagens (JPG, PNG, GIF, WEBP, SVG), ZIP, RAR, 7Z, TXT e CSV.');
        }
        
        // Validar tamanho (20MB)
        $tamanhoMaximo = 20 * 1024 * 1024; // 20MB em bytes
        if ($uploadedFile->getSize() > $tamanhoMaximo) {
            throw new Exception('O arquivo deve ter no máximo 20MB');
        }
        
        // Criar diretório: upload/{resposta_id}/
        $uploadDir = __DIR__ . '/../upload/' . $respostaId . '/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Verificar se é imagem (exceto SVG que não pode ser convertido facilmente)
        $isImagem = strpos($tipoArquivo, 'image/') === 0 && $extensao !== 'svg';
        
        if ($isImagem) {
            // Para imagens (exceto SVG), SEMPRE salvar como .jpg
            $nomeArquivoUnico = uniqid('arquivo_', true) . '_' . time() . '.jpg';
            $caminhoCompleto = $uploadDir . $nomeArquivoUnico;
            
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
        } else {
            // Para documentos, ZIP e SVG, manter extensão original
            $nomeArquivoUnico = uniqid('arquivo_', true) . '_' . time() . '.' . $extensao;
            $caminhoCompleto = $uploadDir . $nomeArquivoUnico;
            $uploadedFile->moveTo($caminhoCompleto);
        }
        
        // Retornar caminho relativo: upload/{resposta_id}/{nome_arquivo}
        return 'upload/' . $respostaId . '/' . $nomeArquivoUnico;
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
     * Atualiza status do desafio diretamente no banco
     * POST /dashboard/api/desafio/{id}/status/direct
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
            
            // Buscar desafio atual para verificar status anterior
            $desafioModel = new Desafio();
            $desafio = $desafioModel->buscarPorId($id);
            $statusAnterior = $desafio ? $desafio['status'] : null;
            
            // Atualizar diretamente no banco de dados
            $pdo = getDatabase();
            $sql = "UPDATE desafio SET status = :status WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $sucesso = $stmt->execute([
                'id' => $id,
                'status' => $novoStatus
            ]);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar status do desafio no banco de dados'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
            }
            
            // Se foi publicado (mudou de rascunho para publicado), criar notificações
            if ($novoStatus === 'publicado' && $statusAnterior === 'rascunho' && $desafio) {
                $this->criarNotificacoesNovoDesafio($desafio);
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Status atualizado com sucesso diretamente no banco de dados',
                'data' => ['status' => $novoStatus]
            ]));
            
            return $response->withHeader('Content-Type', 'application/json');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar status: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar status: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Cria uma nova pergunta para um desafio
     * POST /dashboard/api/desafio/{id}/pergunta
     */
    public function criarPergunta($request, $response, $args)
    {
        error_log('[CRIAR PERGUNTA PHP] ============================================');
        error_log('[CRIAR PERGUNTA PHP] Iniciando criarPergunta()');
        
        try {
            $desafioId = (int)($args['id'] ?? 0);
            error_log('[CRIAR PERGUNTA PHP] Desafio ID recebido: ' . $desafioId);
            
            if ($desafioId <= 0) {
                error_log('[CRIAR PERGUNTA PHP] ERRO: ID do desafio inválido');
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'ID do desafio inválido'
                    ]));
            }
            
            // Obter dados do body (pode ser JSON ou form-data)
            error_log('[CRIAR PERGUNTA PHP] Obtendo dados do body...');
            $body = $request->getParsedBody();
            
            // Se não vier no parsedBody, tentar ler como JSON
            if (empty($body)) {
                error_log('[CRIAR PERGUNTA PHP] Body vazio, tentando ler como JSON...');
                $contentType = $request->getHeaderLine('Content-Type');
                error_log('[CRIAR PERGUNTA PHP] Content-Type: ' . $contentType);
                
                if (strpos($contentType, 'application/json') !== false) {
                    $rawBody = (string)$request->getBody();
                    error_log('[CRIAR PERGUNTA PHP] Raw body length: ' . strlen($rawBody));
                    error_log('[CRIAR PERGUNTA PHP] Raw body: ' . $rawBody);
                    
                    if (!empty($rawBody)) {
                        $body = json_decode($rawBody, true);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            error_log('[CRIAR PERGUNTA PHP] ERRO ao decodificar JSON: ' . json_last_error_msg());
                            $body = [];
                        } else {
                            error_log('[CRIAR PERGUNTA PHP] JSON decodificado com sucesso');
                        }
                    }
                }
            }
            
            error_log('[CRIAR PERGUNTA PHP] Body recebido: ' . json_encode($body, JSON_UNESCAPED_UNICODE));
            
            // Validar dados básicos
            if (empty($body) || !is_array($body)) {
                error_log('[CRIAR PERGUNTA PHP] ERRO: Dados não recebidos ou formato inválido');
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Dados não recebidos ou formato inválido'
                    ]));
            }
            
            // Validar campos obrigatórios
            if (empty($body['pergunta']) || trim($body['pergunta']) === '') {
                error_log('[CRIAR PERGUNTA PHP] ERRO: Pergunta vazia');
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'O texto da pergunta é obrigatório'
                    ]));
            }
            
            if (empty($body['tipo'])) {
                error_log('[CRIAR PERGUNTA PHP] ERRO: Tipo não informado');
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'O tipo da pergunta é obrigatório'
                    ]));
            }
            
            $desafioModel = new Desafio();
            
            // Preparar dados
            error_log('[CRIAR PERGUNTA PHP] Preparando dados...');
            $dados = [
                'pergunta' => trim($body['pergunta']),
                'descricao' => isset($body['descricao']) ? trim($body['descricao']) : null,
                'tipo' => $body['tipo'],
                'opcoes' => isset($body['opcoes']) && is_array($body['opcoes']) ? $body['opcoes'] : null,
                'obrigatoria' => isset($body['obrigatoria']) ? (int)$body['obrigatoria'] : 1
            ];
            
            error_log('[CRIAR PERGUNTA PHP] Dados preparados: ' . json_encode($dados, JSON_UNESCAPED_UNICODE));
            
            // Criar pergunta
            error_log('[CRIAR PERGUNTA PHP] Chamando model->criarPergunta()...');
            $perguntaId = $desafioModel->criarPergunta($desafioId, $dados);
            error_log('[CRIAR PERGUNTA PHP] ✅ Pergunta criada com ID: ' . $perguntaId);
            
            $successResponse = [
                'success' => true,
                'message' => 'Pergunta criada com sucesso',
                'data' => ['id' => $perguntaId]
            ];
            
            error_log('[CRIAR PERGUNTA PHP] Retornando resposta de sucesso');
            error_log('[CRIAR PERGUNTA PHP] ============================================');
            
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
     * PUT /dashboard/api/desafio/pergunta/{id}
     */
    public function atualizarPergunta($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['id'];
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
            
            $desafioModel = new Desafio();
            
            // Se for apenas atualização de ordem ou opções (atualização parcial)
            if (isset($body['ordem']) || isset($body['opcoes'])) {
                $dados = [];
                
                if (isset($body['ordem'])) {
                    $dados['ordem'] = (int)$body['ordem'];
                }
                
                if (isset($body['opcoes'])) {
                    $dados['opcoes'] = $body['opcoes'];
                }
                
                $sucesso = $desafioModel->atualizarPergunta($perguntaId, $dados);
                
                if ($sucesso) {
                    $response->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Pergunta atualizada com sucesso'
                    ]));
                    return $response->withHeader('Content-Type', 'application/json');
                } else {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Pergunta não encontrada'
                    ]));
                    return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
                }
            }
            
            // Validar dados para atualização completa
            if (empty($body['pergunta']) || empty($body['tipo'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Pergunta e tipo são obrigatórios'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            // Preparar dados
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
            
            $sucesso = $desafioModel->atualizarPergunta($perguntaId, $dados);
            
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
     * DELETE /dashboard/api/desafio/pergunta/{id}
     */
    public function excluirPergunta($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['id'];
            
            $desafioModel = new Desafio();
            $sucesso = $desafioModel->excluirPergunta($perguntaId);
            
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
     * Reordena as perguntas de um desafio
     * PUT /dashboard/api/desafio/{id}/perguntas/reordenar
     */
    public function reordenarPerguntas($request, $response, $args)
    {
        try {
            $desafioId = (int)$args['id'];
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
            
            if (empty($body['ordem']) || !is_array($body['ordem'])) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Array de ordem não fornecido ou inválido'
                    ]));
            }
            
            $desafioModel = new Desafio();
            $sucesso = $desafioModel->reordenarPerguntas($desafioId, $body['ordem']);
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Perguntas reordenadas com sucesso'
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
     * Visualiza resposta de um usuário específico
     * GET /dashboard/api/desafio/{id}/resposta/{usuario_id}
     */
    public function visualizarResposta($request, $response, $args)
    {
        try {
            $desafioId = (int)$args['id'];
            $usuarioId = (int)$args['usuario_id'];
            
            $desafioModel = new Desafio();
            
            // Buscar resposta do usuário
            $resposta = $desafioModel->buscarRespostaUsuario($desafioId, $usuarioId);
            
            if (!$resposta) {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Resposta não encontrada'
                    ]));
            }
            
            // Buscar perguntas do desafio para montar a visualização
            $perguntas = $desafioModel->buscarPerguntas($desafioId);
            
            // Montar dados formatados para visualização
            $dadosVisualizacao = [
                'resposta' => $resposta,
                'perguntas' => []
            ];
            
            foreach ($perguntas as $pergunta) {
                $perguntaId = (string)$pergunta['id'];
                $respostaUsuario = $resposta['respostas'][$perguntaId] ?? null;
                $arquivoUsuario = null;
                
                // Buscar arquivo se houver
                if (!empty($resposta['arquivos']) && isset($resposta['arquivos'][$perguntaId])) {
                    $arquivoUsuario = $resposta['arquivos'][$perguntaId];
                }
                
                $dadosVisualizacao['perguntas'][] = [
                    'id' => $pergunta['id'],
                    'pergunta' => $pergunta['pergunta'],
                    'descricao' => $pergunta['descricao'],
                    'tipo' => $pergunta['tipo'],
                    'opcoes' => $pergunta['opcoes'] ?? [],
                    'obrigatoria' => (bool)$pergunta['obrigatoria'],
                    'resposta_usuario' => $respostaUsuario,
                    'arquivo_usuario' => $arquivoUsuario
                ];
            }
            
            return $response->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'data' => $dadosVisualizacao
                ], JSON_UNESCAPED_UNICODE));
                
        } catch (Exception $e) {
            error_log('Erro ao visualizar resposta: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao visualizar resposta: ' . $e->getMessage()
                ]));
        }
    }

    /**
     * Atualiza a resposta de um desafio (resposta da administração, recompensa, etc)
     * PUT /dashboard/api/desafio/{id}/resposta/{usuario_id}
     */
    public function atualizarResposta($request, $response, $args)
    {
        try {
            $desafioId = (int)$args['id'];
            $usuarioId = (int)$args['usuario_id'];
            
            $body = $request->getParsedBody();
            if (empty($body)) {
                $rawBody = (string)$request->getBody();
                if (!empty($rawBody)) {
                    $body = json_decode($rawBody, true);
                }
            }
            
            if (empty($body)) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Nenhum dado fornecido'
                    ]));
            }
            
            $desafioModel = new Desafio();
            
            // Buscar dados do desafio para validação
            $desafioInfo = $desafioModel->buscarPorId($desafioId);
            if (!$desafioInfo) {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Desafio não encontrado'
                    ]));
            }
            
            // Verificar se a resposta existe
            $respostaExistente = $desafioModel->buscarRespostaUsuario($desafioId, $usuarioId);
            if (!$respostaExistente) {
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Resposta não encontrada'
                    ]));
            }
            
            $moedasPermitidas = [];
            if (!empty($desafioInfo['recompensa_moeda_ouro']) && (int)$desafioInfo['recompensa_moeda_ouro'] > 0) {
                $moedasPermitidas[] = 'ouro';
            }
            if (!empty($desafioInfo['recompensa_moeda_prata']) && (int)$desafioInfo['recompensa_moeda_prata'] > 0) {
                $moedasPermitidas[] = 'prata';
            }
            if (empty($moedasPermitidas)) {
                $moedasPermitidas = ['ouro', 'prata'];
            }

            $recompensaMoeda = isset($body['recompensa_moeda']) ? strtolower(trim($body['recompensa_moeda'])) : '';
            if (!$recompensaMoeda || !in_array($recompensaMoeda, $moedasPermitidas, true)) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Moeda inválida: utilize a moeda definida para o desafio'
                    ]));
            }

            $recompensaValor = isset($body['recompensa_valor']) ? (int)$body['recompensa_valor'] : 0;
            if ($recompensaValor < 0) {
                $recompensaValor = 0;
            }

            $valoresMaximos = [
                'ouro' => (int)$desafioInfo['recompensa_moeda_ouro'],
                'prata' => (int)$desafioInfo['recompensa_moeda_prata']
            ];
            $valorMaximoPermitido = $valoresMaximos[$recompensaMoeda] ?? 0;
            if ($recompensaValor > $valorMaximoPermitido) {
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => "Valor da recompensa não pode ultrapassar {$valorMaximoPermitido} {$recompensaMoeda}"
                    ]));
            }

            // Atualizar resposta
            $sucesso = $desafioModel->atualizarResposta($desafioId, $usuarioId, [
                'resposta_admin' => $body['resposta_admin'] ?? null,
                'recompensa_valor' => $recompensaValor,
                'recompensa_moeda' => $recompensaMoeda,
                'status' => $body['status'] ?? 'concluido'
            ]);
            
            if ($sucesso) {
                return $response->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Resposta atualizada com sucesso'
                    ]));
            } else {
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                    ->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao atualizar resposta'
                    ]));
            }
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar resposta: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json')
                ->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar resposta: ' . $e->getMessage()
                ]));
        }
    }

    /**
     * Exporta respostas de um desafio para TXT (formato estético e organizado)
     * GET /dashboard/api/desafio/{id}/respostas/exportar
     */
    public function exportarRespostas($request, $response, $args)
    {
        try {
            $desafioId = (int)$args['id'];
            $queryParams = $request->getQueryParams();
            
            // Aplicar mesmos filtros do método detail
            $filtrosRespostas = [
                'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
                'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
                'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
            ];
            $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
            
            $desafioModel = new Desafio();
            
            // Buscar todas as respostas (sem paginação para exportação)
            $respostas = $desafioModel->buscarRespostas($desafioId, 1, 10000, $filtrosRespostas);
            
            // Buscar perguntas para incluir no cabeçalho
            $perguntas = $desafioModel->buscarPerguntas($desafioId);
            
            // Buscar informações do desafio
            $desafioInfo = $desafioModel->buscarPorId($desafioId);
            
            // Criar conteúdo TXT formatado
            $txtContent = '';
            
            // Cabeçalho do documento
            $txtContent .= str_repeat('=', 80) . "\n";
            $txtContent .= "EXPORTAÇÃO DE RESPOSTAS - DESAFIO\n";
            $txtContent .= str_repeat('=', 80) . "\n\n";
            
            if ($desafioInfo) {
                $txtContent .= "Nome do Desafio: " . ($desafioInfo['nome'] ?? 'N/A') . "\n";
                $txtContent .= "Subtítulo: " . ($desafioInfo['subtitulo'] ?? 'N/A') . "\n";
                if (isset($desafioInfo['tipo']) && !empty($desafioInfo['tipo'])) {
                    $txtContent .= "Tipo: " . ucfirst($desafioInfo['tipo']) . "\n";
                }
                if (isset($desafioInfo['nivel']) && !empty($desafioInfo['nivel'])) {
                    $nivelFormatado = str_replace('_', ' ', $desafioInfo['nivel']);
                    $txtContent .= "Nível: " . ucfirst($nivelFormatado) . "\n";
                }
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
                
                // Campos específicos de desafio
                if (isset($resposta['resposta_admin']) && !empty($resposta['resposta_admin'])) {
                    $txtContent .= "Resposta da Administração: " . $resposta['resposta_admin'] . "\n";
                }
                if (isset($resposta['recompensa_valor']) && $resposta['recompensa_valor'] > 0) {
                    $moeda = isset($resposta['recompensa_moeda']) ? ucfirst($resposta['recompensa_moeda']) : '';
                    $txtContent .= "Recompensa: " . $resposta['recompensa_valor'] . " " . $moeda . "\n";
                }
                
                $txtContent .= "Data de Envio: " . date('d/m/Y H:i', strtotime($resposta['created_at'])) . "\n";
                $txtContent .= "\n";
                
                // Perguntas e Respostas
                $txtContent .= "PERGUNTAS E RESPOSTAS:\n";
                $txtContent .= str_repeat('-', 80) . "\n";
                
                $respostasJson = is_array($resposta['respostas']) ? $resposta['respostas'] : [];
                if (is_string($resposta['respostas'])) {
                    $respostasJson = json_decode($resposta['respostas'], true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $respostasJson = [];
                    }
                }
                
                // Processar arquivos se houver
                $arquivosJson = [];
                if (isset($resposta['arquivos']) && !empty($resposta['arquivos'])) {
                    if (is_string($resposta['arquivos'])) {
                        $arquivosJson = json_decode($resposta['arquivos'], true);
                    } else {
                        $arquivosJson = $resposta['arquivos'];
                    }
                }
                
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
                        case 'upload_documento':
                            $tipoPergunta = 'Upload de Documento';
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
                    
                    // Resposta do usuário
                    if ($respostaPergunta !== null && $respostaPergunta !== '') {
                        if (is_array($respostaPergunta)) {
                            $txtContent .= "    Resposta: " . implode(', ', $respostaPergunta) . "\n";
                        } else {
                            $txtContent .= "    Resposta: " . $respostaPergunta . "\n";
                        }
                    } else {
                        $txtContent .= "    Resposta: (Sem resposta)\n";
                    }
                    
                    // Se houver arquivo associado a esta pergunta
                    if (isset($arquivosJson[$perguntaId]) || isset($arquivosJson[strval($perguntaId)])) {
                        $arquivo = $arquivosJson[$perguntaId] ?? $arquivosJson[strval($perguntaId)];
                        $txtContent .= "    Arquivo: " . $arquivo . "\n";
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
            $response = $response->withHeader('Content-Disposition', 'attachment; filename="respostas_desafio_' . $desafioId . '_' . date('Y-m-d') . '.txt"');
            $response = $response->withHeader('Content-Transfer-Encoding', 'binary');
            
            // Adicionar BOM para UTF-8
            $response->getBody()->write("\xEF\xBB\xBF" . $txtContent);
            
            return $response;
            
        } catch (Exception $e) {
            error_log('Erro ao exportar respostas do desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao exportar respostas: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Adiciona uma opção a uma pergunta
     * POST /dashboard/api/desafio/{id}/pergunta/{pergunta_id}/opcao
     */
    public function adicionarOpcao($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['pergunta_id'];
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
            
            if (empty($body['texto'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Texto da opção é obrigatório'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            
            $desafioModel = new Desafio();
            $opcaoId = $desafioModel->adicionarOpcao($perguntaId, trim($body['texto']));
            
            if ($opcaoId !== false) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Opção adicionada com sucesso',
                    'data' => ['id' => $opcaoId]
                ]));
                return $response->withHeader('Content-Type', 'application/json');
            } else {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Pergunta não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
                
        } catch (Exception $e) {
            error_log('Erro ao adicionar opção: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao adicionar opção: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Remove uma opção de uma pergunta
     * DELETE /dashboard/api/desafio/{id}/pergunta/{pergunta_id}/opcao/{opcao_id}
     */
    public function removerOpcao($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['pergunta_id'];
            $opcaoId = (int)$args['opcao_id'];
            
            $desafioModel = new Desafio();
            $sucesso = $desafioModel->removerOpcao($perguntaId, $opcaoId);
            
            if ($sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Opção removida com sucesso'
                ]));
                return $response->withHeader('Content-Type', 'application/json');
            } else {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Pergunta ou opção não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
                
        } catch (Exception $e) {
            error_log('Erro ao remover opção: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao remover opção: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Retorna as perguntas de um desafio (API Externa)
     * GET /api/desafio/{id}/perguntas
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
            $desafioModel = new Desafio();
            
            // Buscar desafio
            $desafio = $desafioModel->buscarPorId($id);
            
            if (!$desafio) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se está publicado
            if ($desafio['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não está disponível'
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
            
            // Verificar acesso - SOMENTE se o desafio e usuário tem operadores definidos
            // Super Admin tem acesso total
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $temAcesso = PermissionMiddleware::isSuperAdmin();
            
            if (!$temAcesso && !empty($operadoresIds) && isset($desafio['operadores_ids']) && is_array($desafio['operadores_ids']) && !empty($desafio['operadores_ids'])) {
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $desafio['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
            }
            
            if (!$temAcesso && !PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este desafio não está disponível para seu operador'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Buscar perguntas
            $perguntas = $desafioModel->buscarPerguntas($id);
            
            // Verificar se o usuário já respondeu este desafio
            $pdo = getDatabase();
            $sqlRespondido = "SELECT COUNT(*) as total FROM desafio_respostas 
                              WHERE desafio_id = :desafio_id AND usuario_id = :usuario_id";
            $stmtRespondido = $pdo->prepare($sqlRespondido);
            $stmtRespondido->execute([
                'desafio_id' => $id,
                'usuario_id' => $usuarioId
            ]);
            $respondido = (int)$stmtRespondido->fetch(PDO::FETCH_ASSOC)['total'] > 0;
            
            // Processar tipo_quantidade_pessoas e is_grupo
            $tipoQuantidadePessoas = isset($desafio['tipo_quantidade_pessoas']) ? $desafio['tipo_quantidade_pessoas'] : 'Individual';
            $isGrupo = !empty($tipoQuantidadePessoas) && stripos($tipoQuantidadePessoas, 'grupo') === 0;
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'desafio_id' => $desafio['id'],
                    'desafio_nome' => $desafio['nome'],
                    'instrucoes' => isset($desafio['instrucoes']) && trim($desafio['instrucoes']) !== '' ? $desafio['instrucoes'] : null,
                    'tipo_quantidade_pessoas' => $tipoQuantidadePessoas,
                    'is_grupo' => $isGrupo,
                    'respondido' => $respondido,
                    'perguntas' => $perguntas
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar perguntas do desafio: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar perguntas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Recebe e grava respostas de um desafio (API Externa)
     * POST /api/desafio/{id}/responder
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function responder($request, $response, $args)
    {
        $respostaId = null; // Inicializar para uso no catch
        try {
            $desafioId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            
            // Verificar se é multipart/form-data ou JSON
            $contentType = $request->getHeaderLine('Content-Type');
            $isMultipart = strpos($contentType, 'multipart/form-data') !== false;
            
            // Obter dados do body
            $body = $request->getParsedBody();
            
            // Se for multipart, os dados podem vir no parsedBody
            if ($isMultipart && !empty($body)) {
                // Em multipart, respostas podem vir como string JSON que precisa ser decodificada
                if (isset($body['respostas']) && is_string($body['respostas'])) {
                    $respostasDecoded = json_decode($body['respostas'], true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $body['respostas'] = $respostasDecoded;
                    }
                }
            }
            
            // Se não veio no parsedBody, tentar ler como JSON
            if (empty($body) || (!isset($body['respostas']) && !$isMultipart)) {
                if (!$isMultipart) {
                    $rawBody = (string)$request->getBody();
                    if (!empty($rawBody)) {
                        $body = json_decode($rawBody, true);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            $body = [];
                        }
                    }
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
            
            $desafioModel = new Desafio();
            
            // Verificar se desafio existe e está publicado
            $desafio = $desafioModel->buscarPorId($desafioId);
            if (!$desafio) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            
            if ($desafio['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Desafio não está disponível'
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
            
            // Verificar acesso - SOMENTE se o desafio e usuário tem operadores definidos
            // Super Admin tem acesso total
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $temAcesso = PermissionMiddleware::isSuperAdmin();
            
            if (!$temAcesso && !empty($operadoresIds) && isset($desafio['operadores_ids']) && is_array($desafio['operadores_ids']) && !empty($desafio['operadores_ids'])) {
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $desafio['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
            }
            
            if (!$temAcesso && !PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este desafio não está disponível para seu operador'
                ]));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
            }
            
            // Verificar se já respondeu
            $respostaExistente = $desafioModel->buscarRespostaUsuario($desafioId, $usuarioId);
            if ($respostaExistente) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você já respondeu este desafio'
                ]));
                return $response->withStatus(409)->withHeader('Content-Type', 'application/json');
            }
            
            // Buscar perguntas para validar
            $perguntas = $desafioModel->buscarPerguntas($desafioId);
            
            // Obter arquivos enviados
            $uploadedFiles = $request->getUploadedFiles();
            
            // Validar perguntas obrigatórias (com suporte a upload)
            foreach ($perguntas as $pergunta) {
                if ($pergunta['obrigatoria'] == 1) {
                    $perguntaId = (string)$pergunta['id'];
                    
                    // Verificar se a resposta existe e é válida
                    $respostaInvalida = false;
                    $debugInfo = [];
                    
                    // Para perguntas de upload_documento, verificar se o arquivo foi enviado
                    if ($pergunta['tipo'] === 'upload_documento') {
                        $debugInfo['tipo'] = 'upload_documento';
                        $debugInfo['perguntaId'] = $perguntaId;
                        $debugInfo['arquivosRecebidos'] = array_keys($uploadedFiles);
                        
                        // Tentar diferentes formatos de chave
                        $arquivoEncontrado = false;
                        $uploadedFile = null;
                        
                        // Formato 1: arquivos[ID]
                        $arquivoKey1 = "arquivos[{$perguntaId}]";
                        if (isset($uploadedFiles[$arquivoKey1])) {
                            $uploadedFile = $uploadedFiles[$arquivoKey1];
                            $arquivoEncontrado = true;
                            $debugInfo['formatoEncontrado'] = $arquivoKey1;
                        }
                        
                        // Formato 2: arquivos array com ID como chave
                        if (!$arquivoEncontrado && isset($uploadedFiles['arquivos']) && is_array($uploadedFiles['arquivos'])) {
                            $debugInfo['arquivosIsArray'] = true;
                            $debugInfo['arquivosKeys'] = array_keys($uploadedFiles['arquivos']);
                            
                            if (isset($uploadedFiles['arquivos'][$perguntaId])) {
                                $uploadedFile = $uploadedFiles['arquivos'][$perguntaId];
                                $arquivoEncontrado = true;
                                $debugInfo['formatoEncontrado'] = "arquivos[{$perguntaId}] (array)";
                            }
                        }
                        
                        // Verificar se arquivo foi encontrado e está OK
                        if (!$arquivoEncontrado) {
                            $respostaInvalida = true;
                            $debugInfo['erro'] = 'Arquivo não encontrado';
                        } else {
                            $debugInfo['uploadError'] = $uploadedFile->getError();
                            $debugInfo['uploadErrorOK'] = UPLOAD_ERR_OK;
                            
                            if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
                                $respostaInvalida = true;
                                $debugInfo['erro'] = 'Erro no upload';
                            }
                        }
                    } else {
                        // Para outros tipos, verificar no array de respostas
                        $debugInfo['tipo'] = $pergunta['tipo'];
                        $debugInfo['respostaExiste'] = isset($body['respostas'][$perguntaId]);
                        
                        if (!isset($body['respostas'][$perguntaId])) {
                            $respostaInvalida = true;
                        } else {
                            $resposta = $body['respostas'][$perguntaId];
                            $debugInfo['respostaValor'] = $resposta;
                            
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
                    }
                    
                    if ($respostaInvalida) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'A pergunta "' . $pergunta['pergunta'] . '" é obrigatória',
                            'debug' => $debugInfo
                        ]));
                        return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
                    }
                }
            }
            
            // Processar arquivos se houver (inicialmente vazio, será preenchido depois)
            $arquivos = array();
            
            // Gravar resposta primeiro para obter o ID (necessário para criar pasta de upload)
            $pdo = getDatabase();
            $sql = "INSERT INTO desafio_respostas (
                        desafio_id, usuario_id, respostas, arquivos, status, 
                        created_at, updated_at
                    ) VALUES (
                        :desafio_id, :usuario_id, :respostas, :arquivos, 'enviado',
                        NOW(), NOW()
                    )";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'desafio_id' => $desafioId,
                'usuario_id' => $usuarioId,
                'respostas' => json_encode($body['respostas']),
                'arquivos' => null // Será atualizado depois com os arquivos processados
            ]);
            
            $respostaId = (int)$pdo->lastInsertId();
            
            // Processar arquivos se houver (multipart/form-data)
            if ($isMultipart) {
                $uploadedFiles = $request->getUploadedFiles();
                
                // Processar arquivos enviados
                // Os arquivos podem vir com nomes como: arquivos[pergunta_id] ou arquivo_pergunta_{id} ou arquivo_{pergunta_id}
                foreach ($uploadedFiles as $key => $uploadedFile) {
                    // Pode ser um único arquivo ou array de arquivos
                    if (is_array($uploadedFile)) {
                        // Array de arquivos (ex: arquivos[1][0], arquivos[1][1])
                        foreach ($uploadedFile as $subKey => $file) {
                            if (is_array($file)) {
                                // Array aninhado (ex: arquivos[1][0][0])
                                foreach ($file as $subFile) {
                                    if ($subFile->getError() === UPLOAD_ERR_OK) {
                                        $perguntaId = $this->extrairPerguntaId($key, $subKey);
                                        $this->processarArquivoUnico($subFile, $respostaId, $perguntaId, $arquivos);
                                    }
                                }
                            } else {
                                // Arquivo direto no array
                                if ($file->getError() === UPLOAD_ERR_OK) {
                                    $perguntaId = $this->extrairPerguntaId($key, $subKey);
                                    $this->processarArquivoUnico($file, $respostaId, $perguntaId, $arquivos);
                                }
                            }
                        }
                    } else {
                        // Arquivo único
                        if ($uploadedFile->getError() === UPLOAD_ERR_OK) {
                            $perguntaId = $this->extrairPerguntaId($key, null);
                            $this->processarArquivoUnico($uploadedFile, $respostaId, $perguntaId, $arquivos);
                        }
                    }
                }
                
                // Atualizar campo arquivos no banco se houver arquivos processados
                if (!empty($arquivos)) {
                    $sqlUpdateArquivos = "UPDATE desafio_respostas SET arquivos = :arquivos WHERE id = :id";
                    $stmtUpdateArquivos = $pdo->prepare($sqlUpdateArquivos);
                    $stmtUpdateArquivos->execute([
                        'id' => $respostaId,
                        'arquivos' => json_encode($arquivos)
                    ]);
                }
            } else {
                // Se não for multipart, usar arquivos do body (se houver)
                if (!empty($body['arquivos']) && is_array($body['arquivos'])) {
                    $arquivos = $body['arquivos'];
                    $sqlUpdateArquivos = "UPDATE desafio_respostas SET arquivos = :arquivos WHERE id = :id";
                    $stmtUpdateArquivos = $pdo->prepare($sqlUpdateArquivos);
                    $stmtUpdateArquivos->execute([
                        'id' => $respostaId,
                        'arquivos' => json_encode($arquivos)
                    ]);
                }
            }
            
            // Atualizar contador de respostas do desafio
            $sqlUpdate = "UPDATE desafio SET total_respostas = total_respostas + 1 WHERE id = :id";
            $stmtUpdate = $pdo->prepare($sqlUpdate);
            $stmtUpdate->execute(['id' => $desafioId]);
            
            // Aplicar pontos automaticamente após resposta
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            $pontos = [];
            
            // Moedas (ouro e prata)
            // recompensa_moeda_ouro → estrela (ouro na API)
            // recompensa_moeda_prata → diamante (diamante na API)
            if (isset($desafio['recompensa_moeda_ouro']) && $desafio['recompensa_moeda_ouro'] > 0) {
                $pontos['estrela'] = (int)$desafio['recompensa_moeda_ouro'];
            }
            if (isset($desafio['recompensa_moeda_prata']) && $desafio['recompensa_moeda_prata'] > 0) {
                $pontos['diamante'] = (int)$desafio['recompensa_moeda_prata'];
            }
            
            // XP da configuração - verificar se é desafio em grupo ou individual
            require_once __DIR__ . '/../models/XpGainRule.php';
            $xpGainRuleModel = new XpGainRule();
            
            // Verificar se é desafio em grupo (tipo_quantidade_pessoas pode ser 'Grupo_2', 'Grupo_3', etc.)
            $tipoQuantidadePessoas = isset($desafio['tipo_quantidade_pessoas']) ? $desafio['tipo_quantidade_pessoas'] : '';
            $isGrupo = !empty($tipoQuantidadePessoas) && stripos($tipoQuantidadePessoas, 'grupo') === 0;
            
            $activityName = $isGrupo 
                ? 'Conclusão de Desafio em Grupo' 
                : 'Conclusão de Desafio';
            
            $xpAmount = $xpGainRuleModel->buscarXpPorAtividade($activityName);
            if ($xpAmount > 0) {
                $pontos['pontuacao'] = $xpAmount;
            }
            
            if (!empty($pontos)) {
                PontosHelper::aplicarPontos($usuarioId, $usuarioTipo, $pontos, [
                    'categoria' => 'desafio',
                    'titulo' => 'Resposta ao Desafio',
                    'descricao' => 'Pontos recebidos por responder ao desafio: ' . ($desafio['nome'] ?? 'Desafio #' . $desafioId),
                    'referencia' => 'desafio_resposta_' . $respostaId
                ]);
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Respostas enviadas com sucesso',
                'data' => [
                    'resposta_id' => (int)$respostaId,
                    'desafio_id' => $desafioId,
                    'usuario_id' => $usuarioId
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao gravar respostas do desafio: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            // Se houver respostaId, tentar limpar arquivos temporários se houver
            if (isset($respostaId) && $respostaId > 0) {
                $uploadDir = __DIR__ . '/../upload/' . $respostaId . '/';
                if (is_dir($uploadDir)) {
                    // Não remover automaticamente, apenas logar
                    error_log('Arquivos podem ter sido salvos em: ' . $uploadDir);
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao gravar respostas: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json');
        }
    }
    
    /**
     * Cria notificações para clientes quando um novo desafio é publicado
     * 
     * @param array $desafio Dados do desafio
     * @return void
     */
    private function criarNotificacoesNovoDesafio($desafio)
    {
        try {
            require_once __DIR__ . '/../models/Notificacao.php';
            require_once __DIR__ . '/../models/XpGainRule.php';
            
            $desafioId = (int)$desafio['id'];
            $pdo = getDatabase();
            $nomeDesafio = $desafio['nome'] ?? 'Desafio #' . $desafioId;
            
            // Verificar se já existe notificação para este desafio (evitar duplicatas)
            // Verifica notificações do mesmo tipo e com mensagem similar nas últimas 24 horas
            $sqlVerificar = "SELECT COUNT(*) as total FROM notificacoes 
                            WHERE tipo = 'desafio' 
                            AND mensagem LIKE :mensagem_like
                            AND data_criacao >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            $stmtVerificar = $pdo->prepare($sqlVerificar);
            $stmtVerificar->execute([
                'mensagem_like' => '%Novo desafio disponível: ' . $nomeDesafio . '%'
            ]);
            $resultado = $stmtVerificar->fetch(PDO::FETCH_ASSOC);
            
            if ($resultado && (int)$resultado['total'] > 0) {
                error_log("⚠️ Notificação para desafio #{$desafioId} ({$nomeDesafio}) já foi criada recentemente. Pulando criação.");
                return;
            }
            
            // Verificar se é desafio em grupo
            $tipoQuantidadePessoas = isset($desafio['tipo_quantidade_pessoas']) ? $desafio['tipo_quantidade_pessoas'] : '';
            $isGrupo = !empty($tipoQuantidadePessoas) && stripos($tipoQuantidadePessoas, 'grupo') === 0;
            
            // Buscar XP configurada
            $xpGainRuleModel = new XpGainRule();
            $activityName = $isGrupo ? 'Conclusão de Desafio em Grupo' : 'Conclusão de Desafio';
            $xpAmount = $xpGainRuleModel->buscarXpPorAtividade($activityName);
            
            // Calcular total de pontos (moedas + XP) - valores fixos
            $totalPontos = $xpAmount;
            if (isset($desafio['recompensa_moeda_ouro']) && $desafio['recompensa_moeda_ouro'] > 0) {
                $totalPontos += (int)$desafio['recompensa_moeda_ouro'];
            }
            if (isset($desafio['recompensa_moeda_prata']) && $desafio['recompensa_moeda_prata'] > 0) {
                $totalPontos += (int)$desafio['recompensa_moeda_prata'];
            }
            
            $mensagem = 'Novo desafio disponível: ' . $nomeDesafio . '. Aproveite para ganhar +' . $totalPontos . ' Pontos';
            
            // Buscar operadores do desafio
            $operadoresIds = [];
            if (!empty($desafio['operadores_ids']) && is_array($desafio['operadores_ids'])) {
                $operadoresIds = $desafio['operadores_ids'];
            } elseif (!empty($desafio['operadores'])) {
                $operadoresIds = is_array($desafio['operadores']) ? $desafio['operadores'] : json_decode($desafio['operadores'], true);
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
                    'titulo' => 'Novo Desafio Disponível',
                    'mensagem' => $mensagem,
                    'tipo' => 'desafio',
                    'icone' => 'challenge',
                    'prioridade' => 'media'
                ));
                $notificacoesCriadas++;
            }
            
            error_log("✅ Notificações criadas para {$notificacoesCriadas} clientes sobre novo desafio: {$nomeDesafio} (ID: {$desafioId})");

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                $idsClientes = array_map(fn($c) => (int)$c['id'], $clientes);
                NotificacaoHelper::publicarEvento('content.desafio_published', array(
                    'entidade_tipo' => 'desafio',
                    'entidade_id' => $desafioId,
                    'conteudo_nome' => $nomeDesafio,
                    'pontos_estimados' => $totalPontos,
                    'dedup_key' => 'desafio_published:' . $desafioId,
                    'cta_url' => '/desafio/' . $desafioId,
                ), $idsClientes);
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper desafio_published: ' . $e->getMessage());
            }

        } catch (Exception $e) {
            error_log('⚠️ Erro ao criar notificações de novo desafio: ' . $e->getMessage());
        }
    }
}
