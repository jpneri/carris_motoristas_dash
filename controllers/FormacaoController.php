<?php
/**
 * Controller de Formações
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Formacao.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../helpers/UrlHelper.php';

class FormacaoController extends BaseController
{
    /**
     * Exibe a página de cursos
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        try {
            $formacaoModel = new Formacao();
            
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
            
            $resultado = $formacaoModel->listar($filtros, $pagina, $porPagina);
            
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
            
            // Buscar categorias de formação (pode não existir ainda)
            $categorias = [];
            try {
                $sqlCategorias = "SELECT id, nome FROM categorias_formacao WHERE excluido = 0 AND situacao = 'ativo' ORDER BY nome ASC";
                $stmtCategorias = $pdo->query($sqlCategorias);
                $categorias = $stmtCategorias->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                // Se a tabela de categorias não existir, usar array vazio
                $categorias = [];
            }
            
        return $this->render($response, 'formacao.twig', [
                'title' => 'Formações - Carris',
                'formacoes' => $resultado['dados'],
                'operadores' => $operadores,
                'operadores_configurados' => $operadoresConfigurados,
                'categorias' => $categorias,
                'paginacao' => [
                    'total' => $resultado['total'],
                    'pagina' => $resultado['pagina'],
                    'total_paginas' => $resultado['total_paginas'],
                    'por_pagina' => $resultado['por_pagina']
                ],
                'filtros' => $filtros
            ]);
        } catch (PDOException $e) {
            $errorCode = $e->getCode();
            $errorMessage = $e->getMessage();
            
            // Verificar se é erro de tabela não encontrada
            $isTableNotFound = (
                $errorCode == '42S02' || 
                strpos($errorMessage, "doesn't exist") !== false ||
                strpos($errorMessage, "não encontrada") !== false ||
                strpos($errorMessage, "Base table or view not found") !== false ||
                strpos($errorMessage, "Table") !== false && strpos($errorMessage, "doesn't exist") !== false
            );
            
            if ($isTableNotFound) {
                error_log('Tabela formacao não existe. Erro: ' . $errorMessage . ' (Código: ' . $errorCode . ')');
                $response->getBody()->write('
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>Erro - Tabela não encontrada</title>
                        <style>
                            body { font-family: Arial, sans-serif; padding: 40px; text-align: center; background: #1a1a1a; color: #fff; }
                            .error-box { max-width: 600px; margin: 0 auto; padding: 30px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; }
                            h1 { color: #721c24; margin: 0 0 20px 0; display: flex; align-items: center; justify-content: center; gap: 10px; }
                            p { color: #721c24; line-height: 1.6; margin: 10px 0; }
                            code { background: #fff; padding: 2px 6px; border-radius: 3px; font-family: monospace; }
                            a { color: #337ab7; text-decoration: none; }
                            a:hover { text-decoration: underline; }
                            .debug { margin-top: 20px; padding: 10px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; color: #856404; font-size: 12px; text-align: left; }
                        </style>
                    </head>
                    <body>
                        <div class="error-box">
                            <h1>⚠️ Tabela não encontrada</h1>
                            <p>A tabela <strong>formacao</strong> não existe no banco de dados.</p>
                            <p><strong>Para resolver:</strong></p>
                            <p>Execute o script SQL localizado em:<br><code>sql/create_formacao_tables.sql</code></p>
                            <p><a href="/formacao">← Voltar para Formações</a></p>
                            <div class="debug">
                                <strong>Detalhes do erro:</strong><br>
                                Código: ' . htmlspecialchars($errorCode) . '<br>
                                Mensagem: ' . htmlspecialchars($errorMessage) . '
                            </div>
                        </div>
                    </body>
                    </html>
                ');
                return $response->withStatus(500)->withHeader('Content-Type', 'text/html; charset=utf-8');
            }
            
            // Outros erros de banco de dados - logar detalhes
            error_log('Erro ao listar formações: ' . $errorMessage . ' (Código: ' . $errorCode . ')');
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            // Mostrar erro genérico com detalhes
            $response->getBody()->write('
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Erro no Banco de Dados</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 40px; text-align: center; background: #1a1a1a; color: #fff; }
                        .error-box { max-width: 600px; margin: 0 auto; padding: 30px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; }
                        h1 { color: #721c24; }
                        p { color: #721c24; line-height: 1.6; }
                        a { color: #337ab7; text-decoration: none; }
                        .debug { margin-top: 20px; padding: 10px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; color: #856404; font-size: 12px; text-align: left; }
                    </style>
                </head>
                <body>
                    <div class="error-box">
                        <h1>⚠️ Erro no Banco de Dados</h1>
                        <p>Ocorreu um erro ao acessar o banco de dados.</p>
                        <p><a href="/formacao">← Voltar para Formações</a></p>
                        <div class="debug">
                            <strong>Detalhes do erro:</strong><br>
                            Código: ' . htmlspecialchars($errorCode) . '<br>
                            Mensagem: ' . htmlspecialchars($errorMessage) . '<br>
                            <small>Verifique os logs do servidor para mais detalhes.</small>
                        </div>
                    </div>
                </body>
                </html>
            ');
            return $response->withStatus(500)->withHeader('Content-Type', 'text/html; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao listar formações: ' . $e->getMessage());
            $response->getBody()->write('
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Erro</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 40px; text-align: center; }
                        .error-box { max-width: 600px; margin: 0 auto; padding: 30px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; }
                        h1 { color: #721c24; }
                        p { color: #721c24; }
                    </style>
                </head>
                <body>
                    <div class="error-box">
                        <h1>Erro</h1>
                        <p>Ocorreu um erro ao carregar as formações.</p>
                        <p><a href="/formacao">← Voltar</a></p>
                    </div>
                </body>
                </html>
            ');
            return $response->withStatus(500)->withHeader('Content-Type', 'text/html; charset=utf-8');
        }
    }

    /**
     * Exibe a página de detalhes da formação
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
            return $response->withHeader('Location', '/formacao')->withStatus(302);
        }
        
        $formacaoModel = new Formacao();
        $formacao = $formacaoModel->buscarPorId($id);
        
        if (!$formacao) {
            return $response->withHeader('Location', '/formacao')->withStatus(302);
        }
        
        // Validação: OPERADOR ADMIN só pode ver formações dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            if (!PermissionMiddleware::podeGerenciarFormacao($id)) {
                // Redirecionar para listagem se não tiver permissão
                return $response->withHeader('Location', '/formacao')->withStatus(302);
            }
        }
        
        // Buscar módulos com suas aulas
        $modulos = [];
        try {
            $modulos = $formacaoModel->buscarModulos($id);
            foreach ($modulos as &$modulo) {
                $modulo['aulas'] = $formacaoModel->buscarAulas($modulo['id']);
            }
        } catch (Exception $e) {
            error_log('Erro ao buscar módulos: ' . $e->getMessage());
            $modulos = [];
        }
        
        // Buscar perguntas do quiz
        $quiz = ['perguntas' => []];
        try {
            $perguntasQuiz = $formacaoModel->buscarPerguntasQuiz($id);
            $quiz = ['perguntas' => $perguntasQuiz];
        } catch (Exception $e) {
            error_log('Erro ao buscar quiz: ' . $e->getMessage());
        }
        
        // Buscar respostas
        $respostas = ['dados' => [], 'total' => 0, 'pagina' => 1, 'total_paginas' => 1];
        try {
            $queryParams = $request->getQueryParams();
            $paginaRespostas = (int)($queryParams['pagina_respostas'] ?? 1);
            $filtrosRespostas = [
                'operador_id' => !empty($queryParams['operador']) ? (int)$queryParams['operador'] : null,
                'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
                'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
            ];
            $filtrosRespostas = array_filter($filtrosRespostas, function($v) { return $v !== null && $v !== ''; });
            $respostas = $formacaoModel->buscarRespostas($id, $paginaRespostas, 10, $filtrosRespostas);
        } catch (Exception $e) {
            error_log('Erro ao buscar respostas: ' . $e->getMessage());
        }
        
        // Buscar inscritos
        $inscritos = ['dados' => [], 'total' => 0, 'pagina' => 1, 'total_paginas' => 1];
        try {
            $queryParams = $request->getQueryParams();
            $paginaInscritos = (int)($queryParams['pagina_inscritos'] ?? 1);
            $filtrosInscritos = [
                'operador_id' => !empty($queryParams['operador_inscritos']) ? (int)$queryParams['operador_inscritos'] : null,
                'status' => !empty($queryParams['status_inscritos']) ? $queryParams['status_inscritos'] : null,
                'pesquisa' => !empty($queryParams['pesquisa_inscritos']) ? $queryParams['pesquisa_inscritos'] : null
            ];
            $filtrosInscritos = array_filter($filtrosInscritos, function($v) { return $v !== null && $v !== ''; });
            $inscritos = $formacaoModel->buscarInscritos($id, $paginaInscritos, 5, $filtrosInscritos);
        } catch (Exception $e) {
            error_log('Erro ao buscar inscritos: ' . $e->getMessage());
        }
        
        // Buscar estatísticas
        $estatisticas = ['cursando' => 0, 'avaliacao' => 0, 'concluidos' => 0];
        try {
            $estatisticas = $formacaoModel->buscarEstatisticas($id);
        } catch (Exception $e) {
            error_log('Erro ao buscar estatísticas: ' . $e->getMessage());
        }
        
        // Buscar operadores para filtros
        $operadores = [];
        try {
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
        } catch (Exception $e) {
            error_log('Erro ao buscar operadores: ' . $e->getMessage());
        }
        
        // Filtrar operadores_configurados também (usado no template)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        // Buscar categorias de formação
        $categorias = [];
        try {
            $pdo = getDatabase();
            $sqlCategorias = "SELECT id, nome FROM categorias_formacao WHERE excluido = 0 AND situacao = 'ativo' ORDER BY nome ASC";
            $stmtCategorias = $pdo->query($sqlCategorias);
            $categorias = $stmtCategorias->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Erro ao buscar categorias: ' . $e->getMessage());
            $categorias = [];
        }
        
        // Buscar dados de relatório
        $estatisticasRelatorio = [
            'aproveitamento_medio' => 0,
            'taxa_conclusao' => 0,
            'certificados' => 0,
            'total_inscritos' => 0,
            'total_concluidos' => 0
        ];
        $distribuicaoNotas = [];
        $acertoPorPergunta = [];
        $desempenhoPorOperador = [];
        $progressoAulasPorUsuario = [];
        $modulosCompletosPorUsuario = [];
        
        try {
            $estatisticasRelatorio = $formacaoModel->buscarEstatisticasRelatorio($id);
            $distribuicaoNotas = $formacaoModel->buscarDistribuicaoNotas($id);
            $acertoPorPergunta = $formacaoModel->buscarAcertoPorPergunta($id);
            $desempenhoPorOperador = $formacaoModel->buscarDesempenhoPorOperador($id);
            $progressoAulasPorUsuario = $formacaoModel->buscarProgressoAulasPorUsuario($id);
            $modulosCompletosPorUsuario = $formacaoModel->buscarModulosCompletosPorUsuario($id);
        } catch (Exception $e) {
            error_log('Erro ao buscar dados de relatório: ' . $e->getMessage());
        }
        
        return $this->render($response, 'formacao_detail.twig', [
            'title' => 'Detalhes da Formação - Carris',
            'formacao' => $formacao,
            'modulos' => $modulos,
            'quiz' => $quiz,
            'respostas' => $respostas,
            'inscritos' => $inscritos,
            'estatisticas' => $estatisticas,
            'estatisticas_relatorio' => $estatisticasRelatorio,
            'distribuicao_notas' => $distribuicaoNotas,
            'acerto_por_pergunta' => $acertoPorPergunta,
            'desempenho_por_operador' => $desempenhoPorOperador,
            'progresso_aulas_por_usuario' => $progressoAulasPorUsuario,
            'modulos_completos_por_usuario' => $modulosCompletosPorUsuario,
            'operadores' => $operadores,
            'operadores_configurados' => $operadoresConfigurados,
            'categorias' => $categorias,
            'filtros_respostas' => $filtrosRespostas ?? []
        ]);
    }

    /**
     * Retorna uma formação específica (JSON)
     * GET /dashboard/api/formacao/{id}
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
            $formacaoModel = new Formacao();
            $formacao = $formacaoModel->buscarPorId($id);
            
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se tem quiz
            $pdo = getDatabase();
            $temQuiz = false;
            try {
                $sqlTotalPerguntas = "SELECT COUNT(*) as total
                                      FROM formacao_quiz_pergunta 
                                      WHERE formacao_id = :formacao_id 
                                      AND deleted_at IS NULL";
                $stmtTotalPerguntas = $pdo->prepare($sqlTotalPerguntas);
                $stmtTotalPerguntas->execute(['formacao_id' => $id]);
                $totalPerguntas = $stmtTotalPerguntas->fetch(PDO::FETCH_ASSOC);
                $temQuiz = (int)($totalPerguntas['total'] ?? 0) > 0;
            } catch (Exception $e) {
                error_log('Erro ao verificar quiz no show: ' . $e->getMessage());
            }
            
            $formacao['tem_quiz'] = $temQuiz;
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $formacao
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar formação'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exibe a página de edição da formação (usa o mesmo template de detalhes)
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function editar($request, $response, $args)
    {
        // Reutiliza a lógica de detail para manter funcionalidade idêntica
        return $this->detail($request, $response, $args);
    }

    /**
     * Cria uma nova formação (POST)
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
            
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            } else {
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
            
            // Validação de campos obrigatórios
            // Campos que podem ser null: recompensa_moeda, recompensa_moeda_quiz
            $camposObrigatorios = ['nome', 'categoria_id', 'data_expiracao', 'limite_inscricoes', 'descricao', 'recompensa_valor', 'valor_maximo_ganhar', 'minimo_acerto_requerido', 'prazo_resposta'];
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
                if (!isset($dados[$campo]) || $dados[$campo] === '' || $dados[$campo] === null) {
                    $camposVazios[] = $campo;
                }
            }
            
            if (!empty($camposVazios)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Campos obrigatórios não preenchidos: ' . implode(', ', $camposVazios)
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
            
            // Processar upload de imagem se houver
            $uploadedFiles = $request->getUploadedFiles();
            $imagem = null;
            if (!empty($uploadedFiles['imagem'])) {
                try {
                    $imagem = $this->processarUploadImagem($uploadedFiles['imagem']);
                } catch (Exception $e) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Processar e validar operadores (obrigatório)
            $operadores = [];
            if (isset($dados['operadores'])) {
                if (is_string($dados['operadores']) && trim($dados['operadores']) !== '') {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operadores'])), 'is_numeric'));
                } elseif (is_array($dados['operadores']) && !empty($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                }
            }
            
            // Validar que pelo menos um operador foi selecionado
            if (empty($operadores)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Por favor, selecione pelo menos um operador'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Processar recompensa_moeda (pode ser null ou string vazia)
            $recompensaMoeda = null;
            if (isset($dados['recompensa_moeda']) && trim($dados['recompensa_moeda']) !== '') {
                $recompensaMoeda = trim($dados['recompensa_moeda']);
            }
            
            // Processar recompensa_moeda_quiz
            $recompensaMoedaQuiz = null;
            if (isset($dados['recompensa_moeda_quiz']) && trim($dados['recompensa_moeda_quiz']) !== '') {
                $recompensaMoedaQuiz = trim($dados['recompensa_moeda_quiz']);
            }
            
            // Validação: OPERADOR ADMIN só pode criar formação para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode criar formação para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $formacaoModel = new Formacao();
            $id = $formacaoModel->criar([
                'nome' => trim($dados['nome']),
                'categoria_id' => isset($dados['categoria_id']) ? (int)$dados['categoria_id'] : null,
                'imagem' => $imagem,
                'descricao' => trim($dados['descricao'] ?? ''),
                'data_expiracao' => $dados['data_expiracao'],
                'limite_inscricoes' => isset($dados['limite_inscricoes']) ? (int)$dados['limite_inscricoes'] : 0,
                'operadores' => $operadores,
                'status' => $dados['status'] ?? 'rascunho',
                'recompensa_valor' => isset($dados['recompensa_valor']) ? (int)$dados['recompensa_valor'] : 0,
                'recompensa_moeda' => $recompensaMoeda,
                'valor_maximo_ganhar' => isset($dados['valor_maximo_ganhar']) ? (int)$dados['valor_maximo_ganhar'] : 0,
                'minimo_acerto_requerido' => isset($dados['minimo_acerto_requerido']) ? (int)$dados['minimo_acerto_requerido'] : 0,
                'prazo_resposta' => isset($dados['prazo_resposta']) ? (int)$dados['prazo_resposta'] : 0,
                'recompensa_moeda_quiz' => $recompensaMoedaQuiz
            ]);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Formação criada com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro no banco de dados ao criar formação'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao criar formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar formação: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma formação existente (POST/PUT)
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
                error_log('[Formacao] Update: Dados recebidos via $_POST: ' . json_encode(array_keys($dados)));
            }
            // Prioridade 2: getParsedBody
            elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                    error_log('[Formacao] Update: Dados recebidos via getParsedBody: ' . json_encode(array_keys($dados)));
                }
            }
            // Prioridade 3: Tentar JSON
            else {
                $contentType = $request->getHeaderLine('Content-Type');
                if (strpos($contentType, 'application/json') !== false) {
                    $body = (string)$request->getBody();
                    if (!empty($body)) {
                        $json = json_decode($body, true);
                        if (json_last_error() === JSON_ERROR_NONE && !empty($json)) {
                            $dados = $json;
                            error_log('[Formacao] Update: Dados recebidos via JSON: ' . json_encode(array_keys($dados)));
                        }
                    }
                }
            }
            
            // Se ainda não tem dados, verificar se é multipart/form-data e forçar leitura
            if (empty($dados)) {
                $contentType = $request->getHeaderLine('Content-Type');
                error_log('[Formacao] Update: Content-Type: ' . $contentType);
                error_log('[Formacao] Update: $_POST vazio: ' . (empty($_POST) ? 'sim' : 'não'));
                error_log('[Formacao] Update: getParsedBody: ' . ($request->getParsedBody() ? 'existe' : 'vazio'));
                
                // Se for multipart/form-data e $_POST está vazio, pode ser que o PHP não processou
                // Neste caso, tentar forçar o parse do body (mas isso é complexo para multipart)
                // A melhor solução é garantir que o Content-Type está correto no JavaScript
                
                // Verificar se há dados em $_FILES (isso indica que o multipart foi processado)
                if (!empty($_FILES)) {
                    error_log('[Formacao] Update: $_FILES não está vazio, mas $_POST está. Isso indica problema no processamento.');
                }
            }
            
            // IMPORTANTE: Mesmo que $_POST esteja vazio, se houver arquivos, os dados podem estar no body
            // Mas para multipart/form-data, o PHP deveria processar automaticamente
            // Se não processou, pode ser problema de configuração do PHP (post_max_size, upload_max_filesize, etc)
            
            if (empty($dados)) {
                error_log('[Formacao] Update: ERRO - Nenhum dado recebido para formação ID: ' . $id);
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido. Verifique se os campos do formulário estão corretos.'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log('[Formacao] Update: Dados processados com sucesso. Campos: ' . implode(', ', array_keys($dados)));
            
            // Validar que pelo menos um campo foi recebido (exceto remover_imagem)
            $camposValidos = array_filter($dados, function($key) {
                return $key !== 'remover_imagem';
            }, ARRAY_FILTER_USE_KEY);
            
            if (empty($camposValidos)) {
                error_log('[Formacao] Update: ERRO - Nenhum campo válido recebido após processamento');
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado válido recebido. Verifique se o formulário está enviando os dados corretamente.',
                    'debug' => [
                        'content_type' => $request->getHeaderLine('Content-Type'),
                        'post_empty' => empty($_POST),
                        'parsed_body_empty' => empty($request->getParsedBody()),
                        'files_count' => count($request->getUploadedFiles())
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $formacaoAtual = $formacaoModel->buscarPorId($id);
            
            if (!$formacaoAtual) {
                error_log('[Formacao] Update: Formação não encontrada. ID: ' . $id);
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar formato de data se fornecida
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
            
            // Verificar se deve remover a imagem
            $removerImagem = !empty($dados['remover_imagem']) && $dados['remover_imagem'] === '1';
            error_log('[FORMACAO UPDATE] Verificando remoção de imagem. remover_imagem recebido: ' . (isset($dados['remover_imagem']) ? $dados['remover_imagem'] : 'não definido'));
            error_log('[FORMACAO UPDATE] Flag removerImagem: ' . ($removerImagem ? 'true' : 'false'));
            error_log('[FORMACAO UPDATE] Imagem atual da formação: ' . ($formacaoAtual['imagem'] ?? 'não possui'));
            
            // Processar upload de imagem se houver
            $uploadedFiles = $request->getUploadedFiles();
            if (!empty($uploadedFiles['imagem'])) {
                error_log('[FORMACAO UPDATE] Nova imagem recebida no upload');
                // Se houver nova imagem, deletar a antiga
                if (!empty($formacaoAtual['imagem'])) {
                    error_log('[FORMACAO UPDATE] Deletando imagem antiga: ' . $formacaoAtual['imagem']);
                    $this->deletarImagem($formacaoAtual['imagem']);
                }
                try {
                    $imagem = $this->processarUploadImagem($uploadedFiles['imagem']);
                    $dados['imagem'] = $imagem;
                    error_log('[FORMACAO UPDATE] Nova imagem processada com sucesso: ' . $imagem);
                } catch (Exception $e) {
                    error_log('[FORMACAO UPDATE] Erro ao processar nova imagem: ' . $e->getMessage());
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            } elseif ($removerImagem) {
                error_log('[FORMACAO UPDATE] Removendo imagem conforme solicitado');
                // Se foi solicitado remover a imagem, deletar do servidor e banco
                if (!empty($formacaoAtual['imagem'])) {
                    error_log('[FORMACAO UPDATE] Deletando imagem do servidor: ' . $formacaoAtual['imagem']);
                    $this->deletarImagem($formacaoAtual['imagem']);
                    error_log('[FORMACAO UPDATE] Imagem deletada do servidor com sucesso');
                } else {
                    error_log('[FORMACAO UPDATE] Formação não possui imagem para deletar');
                }
                $dados['imagem'] = null;
                error_log('[FORMACAO UPDATE] Campo imagem definido como null no banco de dados');
            } else {
                error_log('[FORMACAO UPDATE] Mantendo imagem atual (não há nova imagem e não foi solicitado remover)');
                // Se não houver nova imagem e não foi solicitado remover, manter a atual
                // Não adicionar 'imagem' ao array $dados para não sobrescrever
            }
            
            // Remover flag do array de dados antes de salvar
            unset($dados['remover_imagem']);
            
            // Processar e validar operadores (obrigatório)
            $operadores = [];
            if (isset($dados['operadores'])) {
                if (is_string($dados['operadores']) && trim($dados['operadores']) !== '') {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operadores'])), 'is_numeric'));
                } elseif (is_array($dados['operadores']) && !empty($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                } else {
                    $operadores = [];
                }
            }
            
            // Validar que pelo menos um operador foi selecionado
            if (empty($operadores)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Por favor, selecione pelo menos um operador'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validação: OPERADOR ADMIN só pode editar formação para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Verificar se pode gerenciar esta formação
                if (!PermissionMiddleware::podeGerenciarFormacao($id)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você não tem permissão para editar esta formação'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Validar todos os operadores fornecidos
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode editar formação para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $dados['operadores'] = $operadores;
            
            // Limpar e processar dados
            if (isset($dados['nome'])) {
                $dados['nome'] = trim($dados['nome']);
            }
            // Processar descricao (sempre processar, mesmo se vazio)
            if (array_key_exists('descricao', $dados)) {
                $dados['descricao'] = isset($dados['descricao']) && trim($dados['descricao']) !== '' 
                    ? trim($dados['descricao']) 
                    : '';
            }
            if (isset($dados['limite_inscricoes'])) {
                $dados['limite_inscricoes'] = (int)$dados['limite_inscricoes'];
            }
            if (isset($dados['recompensa_valor'])) {
                $dados['recompensa_valor'] = (int)$dados['recompensa_valor'];
            }
            // Processar recompensa_moeda (sempre processar, mesmo se null ou vazio)
            if (array_key_exists('recompensa_moeda', $dados)) {
                $dados['recompensa_moeda'] = isset($dados['recompensa_moeda']) && trim($dados['recompensa_moeda']) !== '' 
                    ? trim($dados['recompensa_moeda']) 
                    : null;
            }
            if (isset($dados['valor_maximo_ganhar'])) {
                $dados['valor_maximo_ganhar'] = (int)$dados['valor_maximo_ganhar'];
            }
            if (isset($dados['minimo_acerto_requerido'])) {
                $dados['minimo_acerto_requerido'] = (int)$dados['minimo_acerto_requerido'];
            }
            if (isset($dados['prazo_resposta'])) {
                $dados['prazo_resposta'] = (int)$dados['prazo_resposta'];
            }
            // Processar recompensa_moeda_quiz (sempre processar, mesmo se null ou vazio)
            if (array_key_exists('recompensa_moeda_quiz', $dados)) {
                $dados['recompensa_moeda_quiz'] = isset($dados['recompensa_moeda_quiz']) && trim($dados['recompensa_moeda_quiz']) !== '' 
                    ? trim($dados['recompensa_moeda_quiz']) 
                    : null;
            }
            
            // Atualizar formação
            $sucesso = $formacaoModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada ou erro ao atualizar'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Formação atualizada com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar formação: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui uma formação (DELETE)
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
            $formacaoModel = new Formacao();
            
            $formacao = $formacaoModel->buscarPorId($id);
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $sucesso = $formacaoModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir formação'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Formação excluída com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir formação: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza status de uma formação diretamente
     * POST /dashboard/api/formacao/{id}/status/direct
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
            
            // Tentar pegar dados do body JSON
            $body = (string)$request->getBody();
            $dados = json_decode($body, true);
            
            // Se não conseguir parsear JSON, tentar parsedBody
            if (json_last_error() !== JSON_ERROR_NONE || empty($dados)) {
            $dados = $request->getParsedBody();
            }
            
            if (empty($dados) || !isset($dados['status'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status não fornecido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $statusValidos = ['rascunho', 'publicado', 'expirado', 'arquivado'];
            if (!in_array($dados['status'], $statusValidos)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Status inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $sucesso = $formacaoModel->atualizar($id, ['status' => $dados['status']]);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Status atualizado com sucesso'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar status da formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar status: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            error_log('Erro ao atualizar status: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar status'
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
        $uploadDir = __DIR__ . '/../assets/images/formacao/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Gerar nome único SEMPRE como .jpg
        $nomeArquivo = uniqid('formacao_', true) . '.jpg';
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
        return 'assets/images/formacao/' . $nomeArquivo;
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

    // ============================================
    // MÉTODOS DE MÓDULOS
    // ============================================

    /**
     * Cria um novo módulo
     * POST /dashboard/api/formacao/{id}/modulo
     */
    public function criarModulo($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            
            // Tentar pegar dados de múltiplas fontes
            $dados = [];
            
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            } else {
                $body = (string)$request->getBody();
                if (!empty($body)) {
                    $json = json_decode($body, true);
                    if (json_last_error() === JSON_ERROR_NONE && !empty($json)) {
                        $dados = $json;
                    }
                }
            }
            
            error_log('Dados recebidos em criarModulo: ' . print_r($dados, true));
            error_log('formacaoId: ' . $formacaoId);
            
            if (empty($dados) || empty($dados['titulo'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Título do módulo é obrigatório',
                    'debug' => ['dados_recebidos' => $dados, 'formacao_id' => $formacaoId]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $moduloId = $formacaoModel->criarModulo($formacaoId, [
                'titulo' => trim($dados['titulo'])
            ]);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Módulo criado com sucesso',
                'id' => $moduloId
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao criar módulo: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar módulo: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza um módulo
     * PUT /dashboard/api/formacao/modulo/{id}
     */
    public function atualizarModulo($request, $response, $args)
    {
        try {
            $moduloId = (int)$args['id'];
            $dados = $request->getParsedBody();
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $dadosAtualizar = [];
            if (isset($dados['titulo'])) {
                $dadosAtualizar['titulo'] = trim($dados['titulo']);
            }
            if (isset($dados['ordem'])) {
                $dadosAtualizar['ordem'] = (int)$dados['ordem'];
            }
            
            if (empty($dadosAtualizar)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum campo para atualizar'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $sucesso = $formacaoModel->atualizarModulo($moduloId, $dadosAtualizar);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Módulo não encontrado'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Módulo atualizado com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar módulo: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar módulo'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui um módulo (soft delete)
     * DELETE /dashboard/api/formacao/modulo/{id}
     */
    public function excluirModulo($request, $response, $args)
    {
        try {
            $moduloId = (int)$args['id'];
            
            if ($moduloId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID do módulo inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log("[EXCLUIR MODULO] Iniciando exclusão do módulo ID: {$moduloId}");
            
            $formacaoModel = new Formacao();
            $resultado = $formacaoModel->excluirModulo($moduloId);
            
            error_log("[EXCLUIR MODULO] Resultado: " . json_encode($resultado));
            
            if (!$resultado['success']) {
                $statusCode = strpos($resultado['message'], 'não encontrado') !== false ? 404 : 500;
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => $resultado['message']
                ]));
                return $response->withStatus($statusCode)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => $resultado['message'],
                'aulas_excluidas' => $resultado['aulas_excluidas']
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir módulo: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir módulo: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Reordena módulos
     * PUT /dashboard/api/formacao/{id}/modulos/reordenar
     */
    public function reordenarModulos($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $dados = $request->getParsedBody();
            
            if (empty($dados) || !isset($dados['modulos']) || !is_array($dados['modulos'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Array de IDs de módulos é obrigatório'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $sucesso = $formacaoModel->reordenarModulos($formacaoId, $dados['modulos']);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao reordenar módulos'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Módulos reordenados com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao reordenar módulos: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao reordenar módulos'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    // ============================================
    // MÉTODOS DE AULAS
    // ============================================

    /**
     * Cria uma nova aula
     * POST /dashboard/api/formacao/modulo/{modulo_id}/aula
     */
    public function criarAula($request, $response, $args)
    {
        try {
            $moduloId = (int)$args['modulo_id'];
            
            // Tentar pegar dados de múltiplas fontes (FormData ou JSON)
            $dados = [];
            
            // Verificar se é FormData (multipart/form-data)
            $uploadedFiles = $request->getUploadedFiles();
            $parsedBody = $request->getParsedBody();
            
            if (!empty($parsedBody)) {
                $dados = $parsedBody;
            } elseif (!empty($_POST)) {
                $dados = $_POST;
            }
            
            if (empty($dados) || empty($dados['titulo'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Título da aula é obrigatório'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $aulaId = $formacaoModel->criarAula($moduloId, [
                'titulo' => trim($dados['titulo']),
                'tempo_estudo' => isset($dados['tempo_estudo']) ? (int)$dados['tempo_estudo'] : 0,
                'introducao' => isset($dados['introducao']) ? trim($dados['introducao']) : ''
            ]);
            
            // Processar upload de vídeo se houver
            if (isset($uploadedFiles['video']) && $uploadedFiles['video']->getError() === UPLOAD_ERR_OK) {
                $caminhoVideo = $this->processarUploadArquivoAula($uploadedFiles['video'], $aulaId);
                if ($caminhoVideo) {
                    $nomeVideo = $uploadedFiles['video']->getClientFilename();
                    $formacaoModel->adicionarArquivoAula($aulaId, 'video', $nomeVideo, $caminhoVideo);
                }
            }
            
            // Processar upload de anexos se houver
            // FormData envia anexos[] como array, pode vir como anexos[0], anexos[1], etc.
            if (isset($uploadedFiles['anexos'])) {
                $anexos = $uploadedFiles['anexos'];
                
                // Se for array (anexos[0], anexos[1], etc)
                if (is_array($anexos)) {
                    foreach ($anexos as $anexo) {
                        // Pode ser um UploadedFileInterface direto ou array aninhado
                        if (is_array($anexo)) {
                            // Array aninhado (caso raro)
                            foreach ($anexo as $subAnexo) {
                                if (is_object($subAnexo) && method_exists($subAnexo, 'getError')) {
                                    if ($subAnexo->getError() === UPLOAD_ERR_OK) {
                                        $caminhoAnexo = $this->processarUploadArquivoAula($subAnexo, $aulaId);
                                        if ($caminhoAnexo) {
                                            $nomeAnexo = $subAnexo->getClientFilename();
                                            $formacaoModel->adicionarArquivoAula($aulaId, 'anexo', $nomeAnexo, $caminhoAnexo);
                                        }
                                    }
                                }
                            }
                        } else {
                            // UploadedFileInterface direto
                            if (is_object($anexo) && method_exists($anexo, 'getError')) {
                                if ($anexo->getError() === UPLOAD_ERR_OK) {
                                    $caminhoAnexo = $this->processarUploadArquivoAula($anexo, $aulaId);
                                    if ($caminhoAnexo) {
                                        $nomeAnexo = $anexo->getClientFilename();
                                        $formacaoModel->adicionarArquivoAula($aulaId, 'anexo', $nomeAnexo, $caminhoAnexo);
                                    }
                                }
                            }
                        }
                    }
                } else {
                    // Arquivo único (caso raro)
                    if (is_object($anexos) && method_exists($anexos, 'getError')) {
                        if ($anexos->getError() === UPLOAD_ERR_OK) {
                            $caminhoAnexo = $this->processarUploadArquivoAula($anexos, $aulaId);
                            if ($caminhoAnexo) {
                                $nomeAnexo = $anexos->getClientFilename();
                                $formacaoModel->adicionarArquivoAula($aulaId, 'anexo', $nomeAnexo, $caminhoAnexo);
                            }
                        }
                    }
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Aula criada com sucesso',
                'id' => $aulaId
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao criar aula: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar aula: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma aula
     * PUT /dashboard/api/formacao/aula/{id}
     */
    public function atualizarAula($request, $response, $args)
    {
        try {
            $aulaId = (int)$args['id'];
            $dados = $request->getParsedBody();
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $dadosAtualizar = [];
            if (isset($dados['titulo'])) {
                $dadosAtualizar['titulo'] = trim($dados['titulo']);
            }
            if (isset($dados['tempo_estudo'])) {
                $dadosAtualizar['tempo_estudo'] = (int)$dados['tempo_estudo'];
            }
            if (isset($dados['introducao'])) {
                $dadosAtualizar['introducao'] = trim($dados['introducao']);
            }
            
            if (empty($dadosAtualizar)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum campo para atualizar'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $sucesso = $formacaoModel->atualizarAula($aulaId, $dadosAtualizar);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Aula não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Aula atualizada com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar aula: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar aula'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui uma aula
     * DELETE /dashboard/api/formacao/aula/{id}
     */
    /**
     * Exclui uma aula (soft delete)
     * DELETE /dashboard/api/formacao/aula/{id}
     */
    public function excluirAula($request, $response, $args)
    {
        try {
            $aulaId = (int)$args['id'];
            
            if ($aulaId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID da aula inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log("[EXCLUIR AULA] Iniciando exclusão da aula ID: {$aulaId}");
            
            $formacaoModel = new Formacao();
            $resultado = $formacaoModel->excluirAula($aulaId);
            
            error_log("[EXCLUIR AULA] Resultado: " . json_encode($resultado));
            
            if (!$resultado['success']) {
                $statusCode = strpos($resultado['message'], 'não encontrada') !== false ? 404 : 500;
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => $resultado['message']
                ]));
                return $response->withStatus($statusCode)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => $resultado['message'],
                'arquivos_excluidos' => $resultado['arquivos_excluidos']
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir aula: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir aula: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Adiciona arquivo a uma aula
     * POST /dashboard/api/formacao/aula/{id}/arquivo
     */
    public function adicionarArquivoAula($request, $response, $args)
    {
        try {
            $aulaId = (int)$args['id'];
            $uploadedFiles = $request->getUploadedFiles();
            $dados = $request->getParsedBody();
            
            if (empty($uploadedFiles['arquivo'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Arquivo não fornecido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $tipo = isset($dados['tipo']) && in_array($dados['tipo'], ['video', 'anexo']) 
                ? $dados['tipo'] 
                : 'anexo';
            
            $uploadedFile = $uploadedFiles['arquivo'];
            $caminhoArquivo = $this->processarUploadArquivoAula($uploadedFile, $aulaId);
            
            if (!$caminhoArquivo) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao processar arquivo'
                ]));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $nomeArquivo = $uploadedFile->getClientFilename();
            $formacaoModel = new Formacao();
            $arquivoId = $formacaoModel->adicionarArquivoAula($aulaId, $tipo, $nomeArquivo, $caminhoArquivo);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Arquivo adicionado com sucesso',
                'id' => $arquivoId,
                'caminho' => $caminhoArquivo
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao adicionar arquivo: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao adicionar arquivo: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Remove arquivo de uma aula
     * DELETE /dashboard/api/formacao/aula/arquivo/{id}
     */
    public function removerArquivoAula($request, $response, $args)
    {
        try {
            $arquivoId = (int)$args['id'];
            
            error_log("[REMOVER ARQUIVO AULA] Iniciando remoção do arquivo ID: {$arquivoId}");
            
            $formacaoModel = new Formacao();
            
            // Buscar informações do arquivo antes de remover
            $arquivo = $formacaoModel->buscarArquivoPorId($arquivoId);
            
            error_log("[REMOVER ARQUIVO AULA] Arquivo encontrado: " . ($arquivo ? json_encode($arquivo) : 'não encontrado'));
            
            if (!$arquivo) {
                error_log("[REMOVER ARQUIVO AULA] Arquivo não encontrado para ID: {$arquivoId}");
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Arquivo não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Deletar arquivo físico do servidor
            if (!empty($arquivo['caminho'])) {
                $caminhoCompleto = __DIR__ . '/../' . $arquivo['caminho'];
                error_log("[REMOVER ARQUIVO AULA] Tentando deletar arquivo físico: {$caminhoCompleto}");
                
                if (file_exists($caminhoCompleto) && is_file($caminhoCompleto)) {
                    try {
                        unlink($caminhoCompleto);
                        error_log("[REMOVER ARQUIVO AULA] Arquivo físico deletado com sucesso: {$caminhoCompleto}");
                    } catch (Exception $e) {
                        error_log("[REMOVER ARQUIVO AULA] Erro ao deletar arquivo físico: " . $e->getMessage());
                        // Continuar mesmo se não conseguir deletar o arquivo físico
                    }
                } else {
                    error_log("[REMOVER ARQUIVO AULA] Arquivo físico não encontrado ou não é um arquivo: {$caminhoCompleto}");
                }
            } else {
                error_log("[REMOVER ARQUIVO AULA] Arquivo não possui caminho definido");
            }
            
            // Fazer hard delete no banco
            error_log("[REMOVER ARQUIVO AULA] Executando hard delete no banco de dados para ID: {$arquivoId}");
            $sucesso = $formacaoModel->removerArquivoAula($arquivoId);
            
            error_log("[REMOVER ARQUIVO AULA] Resultado do hard delete: " . ($sucesso ? 'sucesso' : 'falhou'));
            
            if (!$sucesso) {
                error_log("[REMOVER ARQUIVO AULA] Falha ao remover arquivo do banco de dados");
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao remover arquivo do banco de dados'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log("[REMOVER ARQUIVO AULA] Arquivo removido com sucesso. ID: {$arquivoId}, Tipo: {$arquivo['tipo']}, Nome: {$arquivo['nome']}");
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Arquivo removido com sucesso',
                'tipo' => $arquivo['tipo'] ?? null
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log("[REMOVER ARQUIVO AULA] EXCEÇÃO: " . $e->getMessage());
            error_log("[REMOVER ARQUIVO AULA] Stack trace: " . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao remover arquivo: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Processa upload de arquivo para aula
     */
    /**
     * Processa upload de arquivo para aula (similar ao sistema de desafios)
     * 
     * @param \Psr\Http\Message\UploadedFileInterface $uploadedFile
     * @param int $aulaId ID da aula
     * @return string|null Caminho relativo do arquivo ou null
     */
    private function processarUploadArquivoAula($uploadedFile, $aulaId)
    {
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return null;
        }
        
        // Tipos permitidos
        $tiposPermitidos = [
            'video/mp4', 'video/mpeg', 'video/quicktime', 'video/x-msvideo',
            'application/pdf',
            'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'image/jpeg', 'image/png', 'image/gif', 'image/webp'
        ];
        
        $tipoArquivo = $uploadedFile->getClientMediaType();
        $nomeArquivo = $uploadedFile->getClientFilename();
        $extensao = strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION));
        
        // Validar tipo
        if (!in_array($tipoArquivo, $tiposPermitidos)) {
            throw new Exception('Tipo de arquivo não permitido. Tipos aceitos: vídeo (MP4, MPEG, MOV, AVI), PDF, Word, imagens (JPEG, PNG, GIF, WEBP)');
        }
        
        // Validar tamanho (100MB para vídeos, 20MB para outros)
        $tamanhoMaximo = strpos($tipoArquivo, 'video/') === 0 ? 100 * 1024 * 1024 : 20 * 1024 * 1024;
        if ($uploadedFile->getSize() > $tamanhoMaximo) {
            throw new Exception('Arquivo muito grande. Máximo: ' . ($tamanhoMaximo / 1024 / 1024) . 'MB');
        }
        
        // Criar diretório (similar ao sistema de desafios)
        $uploadDir = __DIR__ . '/../assets/formacao/aula/' . $aulaId . '/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Verificar se é imagem
        $isImagem = strpos($tipoArquivo, 'image/') === 0;
        
        if ($isImagem) {
            // Para imagens, SEMPRE salvar como .jpg
            $nomeArquivoUnico = uniqid('aula_', true) . '.jpg';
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
            // Para vídeos e documentos, manter extensão original
            $nomeArquivoUnico = uniqid('aula_', true) . '.' . $extensao;
            $caminhoCompleto = $uploadDir . $nomeArquivoUnico;
            $uploadedFile->moveTo($caminhoCompleto);
        }
        
        // Retornar caminho relativo (similar ao sistema de desafios)
        return 'assets/formacao/aula/' . $aulaId . '/' . $nomeArquivoUnico;
    }

    // ============================================
    // MÉTODOS DE QUIZ
    // ============================================

    /**
     * Cria uma nova pergunta de quiz
     * POST /dashboard/api/formacao/{id}/quiz/pergunta
     */
    public function criarPerguntaQuiz($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $dados = $request->getParsedBody();
            
            if (empty($dados) || empty($dados['pergunta'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Pergunta é obrigatória'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar resposta correta
            if (empty($dados['resposta_correta']) || trim($dados['resposta_correta']) === '') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'A resposta correta é obrigatória'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $opcoesErradas = [];
            if (isset($dados['opcoes_erradas']) && is_array($dados['opcoes_erradas'])) {
                $opcoesErradas = array_filter(array_map('trim', $dados['opcoes_erradas']), function($v) {
                    return !empty($v);
                });
            }
            
            $formacaoModel = new Formacao();
            $perguntaId = $formacaoModel->criarPerguntaQuiz($formacaoId, [
                'pergunta' => trim($dados['pergunta']),
                'resposta_correta' => trim($dados['resposta_correta']),
                'opcoes_erradas' => $opcoesErradas,
                'posicao_resposta_correta' => isset($dados['posicao_resposta_correta']) ? (int)$dados['posicao_resposta_correta'] : 0
            ]);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Pergunta criada com sucesso',
                'id' => $perguntaId
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao criar pergunta: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar pergunta'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma pergunta de quiz
     * PUT /dashboard/api/formacao/quiz/pergunta/{id}
     */
    public function atualizarPerguntaQuiz($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['id'];
            $dados = $request->getParsedBody();
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $dadosAtualizar = [];
            if (isset($dados['pergunta'])) {
                $dadosAtualizar['pergunta'] = trim($dados['pergunta']);
            }
            if (isset($dados['resposta_correta'])) {
                // Validar que resposta correta não está vazia
                $respostaCorreta = trim($dados['resposta_correta']);
                if (empty($respostaCorreta)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'A resposta correta é obrigatória e não pode ser vazia'
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                $dadosAtualizar['resposta_correta'] = $respostaCorreta;
            }
            if (isset($dados['opcoes_erradas']) && is_array($dados['opcoes_erradas'])) {
                $opcoesErradas = array_filter(array_map('trim', $dados['opcoes_erradas']), function($v) {
                    return !empty($v);
                });
                $dadosAtualizar['opcoes_erradas'] = $opcoesErradas;
            }
            if (isset($dados['posicao_resposta_correta'])) {
                $dadosAtualizar['posicao_resposta_correta'] = (int)$dados['posicao_resposta_correta'];
            }
            if (isset($dados['ordem'])) {
                $dadosAtualizar['ordem'] = (int)$dados['ordem'];
            }
            
            if (empty($dadosAtualizar)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum campo para atualizar'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $sucesso = $formacaoModel->atualizarPerguntaQuiz($perguntaId, $dadosAtualizar);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Pergunta não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Pergunta atualizada com sucesso'
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar pergunta: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar pergunta'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui uma pergunta de quiz
     * DELETE /dashboard/api/formacao/quiz/pergunta/{id}
     */
    /**
     * Exclui uma pergunta de quiz (soft delete)
     * DELETE /dashboard/api/formacao/quiz/pergunta/{id}
     */
    public function excluirPerguntaQuiz($request, $response, $args)
    {
        try {
            $perguntaId = (int)$args['id'];
            
            if ($perguntaId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID da pergunta inválido'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log("[EXCLUIR PERGUNTA QUIZ] Iniciando exclusão da pergunta ID: {$perguntaId}");
            
            $formacaoModel = new Formacao();
            $resultado = $formacaoModel->excluirPerguntaQuiz($perguntaId);
            
            error_log("[EXCLUIR PERGUNTA QUIZ] Resultado: " . json_encode($resultado));
            
            if (!$resultado['success']) {
                $statusCode = strpos($resultado['message'], 'não encontrada') !== false ? 404 : 500;
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => $resultado['message']
                ]));
                return $response->withStatus($statusCode)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => $resultado['message'],
                'opcoes_excluidas' => $resultado['opcoes_excluidas']
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir pergunta: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir pergunta: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    // ============================================
    // MÉTODOS DE RESPOSTAS E INSCRITOS
    // ============================================

    /**
     * Busca respostas de uma formação
     * GET /dashboard/api/formacao/{id}/respostas
     */
    public function buscarRespostas($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $queryParams = $request->getQueryParams();
            
            $pagina = (int)($queryParams['pagina'] ?? 1);
            $filtros = [
                'operador_id' => !empty($queryParams['operador_id']) ? (int)$queryParams['operador_id'] : null,
                'data' => !empty($queryParams['data']) ? $queryParams['data'] : null,
                'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
            ];
            $filtros = array_filter($filtros, function($v) { return $v !== null && $v !== ''; });
            
            $formacaoModel = new Formacao();
            $resultado = $formacaoModel->buscarRespostas($formacaoId, $pagina, 10, $filtros);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $resultado
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar respostas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar respostas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca inscritos de uma formação
     * GET /dashboard/api/formacao/{id}/inscritos
     */
    public function buscarInscritos($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $queryParams = $request->getQueryParams();
            
            $pagina = (int)($queryParams['pagina'] ?? 1);
            $filtros = [
                'operador_id' => !empty($queryParams['operador_id']) ? (int)$queryParams['operador_id'] : null,
                'status' => !empty($queryParams['status']) ? $queryParams['status'] : null,
                'pesquisa' => !empty($queryParams['pesquisa']) ? $queryParams['pesquisa'] : null
            ];
            $filtros = array_filter($filtros, function($v) { return $v !== null && $v !== ''; });
            
            $formacaoModel = new Formacao();
            $resultado = $formacaoModel->buscarInscritos($formacaoId, $pagina, 5, $filtros);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $resultado
            ]));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar inscritos: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar inscritos'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exporta respostas de uma formação
     * GET /dashboard/api/formacao/{id}/respostas/exportar
     */
    public function exportarRespostas($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            
            $formacaoModel = new Formacao();
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar todas as respostas (sem paginação)
            $resultado = $formacaoModel->buscarRespostas($formacaoId, 1, 10000, []);
            
            // Gerar CSV
            $csv = "Utilizador,Operador,Enviado em,Aproveitamento,Status\n";
            foreach ($resultado['dados'] as $resposta) {
                $csv .= sprintf(
                    '"%s","%s","%s","%s","%s"' . "\n",
                    $resposta['usuario_nome'] ?? '',
                    $resposta['operador_nome'] ?? '',
                    $resposta['created_at'] ?? '',
                    $resposta['aproveitamento'] ?? 0,
                    $resposta['status'] ?? ''
                );
            }
            
            $response->getBody()->write($csv);
            return $response
                ->withHeader('Content-Type', 'text/csv; charset=utf-8')
                ->withHeader('Content-Disposition', 'attachment; filename="formacao_' . $formacaoId . '_respostas.csv"');
            
        } catch (Exception $e) {
            error_log('Erro ao exportar respostas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao exportar respostas'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Retorna dados do relatório de uma formação
     * GET /dashboard/api/formacao/{id}/relatorio
     */
    public function getRelatorio($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            
            $formacaoModel = new Formacao();
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar todos os dados de relatório
            $estatisticasRelatorio = $formacaoModel->buscarEstatisticasRelatorio($formacaoId);
            $distribuicaoNotas = $formacaoModel->buscarDistribuicaoNotas($formacaoId);
            $acertoPorPergunta = $formacaoModel->buscarAcertoPorPergunta($formacaoId);
            $desempenhoPorOperador = $formacaoModel->buscarDesempenhoPorOperador($formacaoId);
            $progressoAulasPorUsuario = $formacaoModel->buscarProgressoAulasPorUsuario($formacaoId);
            $modulosCompletosPorUsuario = $formacaoModel->buscarModulosCompletosPorUsuario($formacaoId);
            
            $relatorio = [
                'formacao_id' => $formacaoId,
                'formacao_nome' => $formacao['nome'] ?? '',
                'estatisticas' => $estatisticasRelatorio,
                'distribuicao_notas' => $distribuicaoNotas,
                'acerto_por_pergunta' => $acertoPorPergunta,
                'desempenho_por_operador' => $desempenhoPorOperador,
                'progresso_aulas_por_usuario' => $progressoAulasPorUsuario,
                'modulos_completos_por_usuario' => $modulosCompletosPorUsuario
            ];
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $relatorio
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar relatório de formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar relatório: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Detalhe de uma resposta (inscrição) de formação
     * GET /dashboard/api/formacao/resposta/{inscricao_id}
     */
    public function detalheResposta($request, $response, $args)
    {
        try {
            $inscricaoId = (int)$args['inscricao_id'];
            
            if ($inscricaoId <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Inscrição inválida'
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoModel = new Formacao();
            $detalhe = $formacaoModel->buscarDetalheResposta($inscricaoId);
            
            if (!$detalhe) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Resposta não encontrada'
                ]));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $detalhe
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar detalhe de resposta: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar detalhe de resposta'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    // ============================================
    // MÉTODOS DE API EXTERNA (Mobile App)
    // ============================================

    /**
     * Lista formações disponíveis para o usuário (filtradas por operador e status publicado)
     * GET /api/formacao
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function list($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Obter operadores do usuário
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Buscar todas as formações com status publicado usando o método listar do model
            $filtros = ['status' => 'publicado'];
            if (!empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
            
            $resultado = $formacaoModel->listar($filtros, 1, 1000); // Buscar todas (até 1000)
            $formacoes = $resultado['dados'];
            
            // Filtrar por operadores no PHP (se necessário)
            if (!empty($operadoresIds) && !empty($formacoes)) {
                $formacoes = array_filter($formacoes, function($formacao) use ($operadoresIds) {
                    // Se a formação não tem operadores definidos, mostrar para todos
                    if (empty($formacao['operadores_ids'])) {
                        return true;
                    }
                    // Verificar se algum operador do usuário está na lista de operadores da formação
                    foreach ($operadoresIds as $operadorId) {
                        if (in_array($operadorId, $formacao['operadores_ids'])) {
                            return true;
                        }
                    }
                    return false;
                });
                $formacoes = array_values($formacoes); // Reindexar array
            }
            
            // Verificar inscrições
            $formacaoIds = array_column($formacoes, 'id');
            $inscritos = [];
            if (!empty($formacaoIds)) {
                $placeholders = implode(',', array_fill(0, count($formacaoIds), '?'));
                $sqlInscritos = "SELECT formacao_id FROM formacao_inscricao 
                                WHERE formacao_id IN ($placeholders) AND usuario_id = ? AND deleted_at IS NULL";
                $stmtInscritos = $pdo->prepare($sqlInscritos);
                $stmtInscritos->execute(array_merge($formacaoIds, [$usuarioId]));
                $inscritos = array_column($stmtInscritos->fetchAll(PDO::FETCH_ASSOC), 'formacao_id');
            }
            
            // Adicionar flag de inscrito e processar imagens
            foreach ($formacoes as &$formacao) {
                $formacao['inscrito'] = in_array($formacao['id'], $inscritos);
            }
            
            // Buscar inscrições para verificar quiz respondido
            $inscricoesMap = [];
            $inscricoesAproveitamento = [];
            if (!empty($formacaoIds)) {
                $placeholders = implode(',', array_fill(0, count($formacaoIds), '?'));
                $sqlInscricoes = "SELECT formacao_id, id as inscricao_id, aproveitamento 
                                 FROM formacao_inscricao 
                                 WHERE formacao_id IN ($placeholders) AND usuario_id = ? AND deleted_at IS NULL";
                $stmtInscricoes = $pdo->prepare($sqlInscricoes);
                $stmtInscricoes->execute(array_merge($formacaoIds, [$usuarioId]));
                $inscricoesResult = $stmtInscricoes->fetchAll(PDO::FETCH_ASSOC);
                foreach ($inscricoesResult as $insc) {
                    $formacaoIdKey = (int)$insc['formacao_id'];
                    $inscricoesMap[$formacaoIdKey] = (int)$insc['inscricao_id'];
                    $inscricoesAproveitamento[$formacaoIdKey] = isset($insc['aproveitamento']) ? (float)$insc['aproveitamento'] : null;
                }
            }
            
            // Buscar módulos e aulas para cada formação
            foreach ($formacoes as &$formacao) {
                $formacaoId = (int)$formacao['id'];
                
                // Verificar se tem quiz e se foi respondido
                $temQuiz = false;
                $quizRespondido = false;
                try {
                    $sqlTotalPerguntas = "SELECT COUNT(*) as total
                                          FROM formacao_quiz_pergunta 
                                          WHERE formacao_id = :formacao_id 
                                          AND deleted_at IS NULL";
                    $stmtTotalPerguntas = $pdo->prepare($sqlTotalPerguntas);
                    $stmtTotalPerguntas->execute(['formacao_id' => $formacaoId]);
                    $totalPerguntas = $stmtTotalPerguntas->fetch(PDO::FETCH_ASSOC);
                    $totalPerguntasQuiz = (int)($totalPerguntas['total'] ?? 0);
                    $temQuiz = $totalPerguntasQuiz > 0;
                    
                    if ($temQuiz && isset($inscricoesMap[$formacaoId])) {
                        $inscricaoId = $inscricoesMap[$formacaoId];
                        $sqlRespostas = "SELECT COUNT(DISTINCT pergunta_id) as total_respondidas
                                        FROM formacao_respostas 
                                        WHERE formacao_id = :formacao_id 
                                        AND inscricao_id = :inscricao_id 
                                        AND deleted_at IS NULL";
                        $stmtRespostas = $pdo->prepare($sqlRespostas);
                        $stmtRespostas->execute([
                            'formacao_id' => $formacaoId, 
                            'inscricao_id' => $inscricaoId
                        ]);
                        $resultadoRespostas = $stmtRespostas->fetch(PDO::FETCH_ASSOC);
                        $totalPerguntasRespondidas = (int)($resultadoRespostas['total_respondidas'] ?? 0);
                        
                        // Verificar se todas as perguntas foram respondidas E se atingiu o mínimo de acerto
                        $todasPerguntasRespondidas = $totalPerguntasRespondidas >= $totalPerguntasQuiz;
                        
                        if ($todasPerguntasRespondidas) {
                            // Buscar aproveitamento da inscrição e mínimo requerido da formação
                            $aproveitamento = isset($inscricoesAproveitamento[$formacaoId]) ? $inscricoesAproveitamento[$formacaoId] : null;
                            $minimoAcertoRequerido = (int)($formacao['minimo_acerto_requerido'] ?? 0);
                            
                            // Quiz foi respondido apenas se atingiu o mínimo de acerto
                            if ($aproveitamento !== null && $minimoAcertoRequerido > 0) {
                                $quizRespondido = $aproveitamento >= $minimoAcertoRequerido;
                            } else if ($minimoAcertoRequerido == 0) {
                                // Se não há mínimo definido, considerar respondido se todas as perguntas foram respondidas
                                $quizRespondido = true;
                            } else {
                                // Se não há aproveitamento calculado ainda, não está respondido
                                $quizRespondido = false;
                            }
                        } else {
                            $quizRespondido = false;
                        }
                    }
                } catch (Exception $e) {
                    error_log('Erro ao verificar quiz na listagem: ' . $e->getMessage());
                }
                
                $formacao['tem_quiz'] = $temQuiz;
                $formacao['quiz_respondido'] = $quizRespondido;
                
                // Calcular duração dinamicamente
                $formacao['duracao'] = $this->calcularDuracaoFormacao($formacaoId);
                
                // Adicionar valor_a_ganhar após recompensa_moeda
                $formacao['valor_a_ganhar'] = (int)($formacao['recompensa_valor'] ?? 0);
                
                // Buscar módulos
                $modulos = $formacaoModel->buscarModulos($formacaoId);
                
                // Para cada módulo, buscar aulas com arquivos
                foreach ($modulos as &$modulo) {
                    $aulas = $formacaoModel->buscarAulas($modulo['id']);
                    
                    // Processar cada aula para incluir informações de vídeos e arquivos
                    foreach ($aulas as &$aula) {
                        $aula['tem_video'] = !empty($aula['videos']);
                        $aula['tem_arquivos'] = !empty($aula['anexos']);
                        $aula['total_videos'] = count($aula['videos']);
                        $aula['total_arquivos'] = count($aula['anexos']);
                    }
                    
                    $modulo['aulas'] = $aulas;
                    $modulo['total_aulas'] = count($aulas);
                    $modulo['tem_video'] = !empty(array_filter($aulas, function($a) { return !empty($a['videos']); }));
                    $modulo['tem_arquivos'] = !empty(array_filter($aulas, function($a) { return !empty($a['anexos']); }));
                }
                
                $formacao['modulos'] = $modulos;
                $formacao['inscrito'] = (int)$formacao['inscrito'] > 0;
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $formacoes
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar formações: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar formações'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Retorna detalhes completos de uma formação (conteúdo completo)
     * GET /api/formacoes/{id}/conteudo
     * Só retorna se o usuário estiver inscrito
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function conteudo($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se está publicado
            if ($formacao['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não está disponível'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar permissão por operador
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Verificar acesso - SOMENTE se a formação e usuário tem operadores definidos
            if (!empty($operadoresIds) && !empty($formacao['operadores_ids'])) {
                $temAcesso = false;
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $formacao['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Esta formação não está disponível para seu operador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // VERIFICAR SE USUÁRIO ESTÁ INSCRITO (OPCIONAL)
            $sqlInscricao = "SELECT id, status, progresso_atual, progresso_total, aproveitamento 
                            FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id AND deleted_at IS NULL
                            LIMIT 1";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            $estaInscrito = $inscricao !== false;
            
            // Buscar progresso de aulas se estiver inscrito
            $progressoAulas = array();
            if ($estaInscrito && isset($inscricao['id'])) {
                $progressoAulas = $formacaoModel->buscarProgressoPorInscricao((int)$inscricao['id']);
            }
            
            // Buscar módulos com aulas e arquivos
            $modulos = $formacaoModel->buscarModulos($formacaoId);
            foreach ($modulos as &$modulo) {
                $aulas = $formacaoModel->buscarAulas($modulo['id']);
                
                // Processar cada aula com detalhes completos
                $aulasAssistidasModulo = 0;
                foreach ($aulas as &$aula) {
                    // Já vem com videos e anexos do método buscarAulas
                    $aula['tem_video'] = !empty($aula['videos']);
                    $aula['tem_arquivos'] = !empty($aula['anexos']);
                    $aula['total_videos'] = count($aula['videos']);
                    $aula['total_arquivos'] = count($aula['anexos']);
                    
                    // Adicionar informação de progresso se estiver inscrito
                    if ($estaInscrito) {
                        $aulaId = (int)$aula['id'];
                        $aula['assistida'] = isset($progressoAulas[$aulaId]) ? $progressoAulas[$aulaId] : false;
                        if ($aula['assistida']) {
                            $aulasAssistidasModulo++;
                        }
                    } else {
                        $aula['assistida'] = false;
                    }
                }
                
                $modulo['aulas'] = $aulas;
                $modulo['total_aulas'] = count($aulas);
                $modulo['tem_video'] = !empty(array_filter($aulas, function($a) { return !empty($a['videos']); }));
                $modulo['tem_arquivos'] = !empty(array_filter($aulas, function($a) { return !empty($a['anexos']); }));
                
                // Adicionar informações de progresso do módulo se estiver inscrito
                if ($estaInscrito && $modulo['total_aulas'] > 0) {
                    $modulo['aulas_assistidas'] = $aulasAssistidasModulo;
                    $modulo['concluido'] = $aulasAssistidasModulo >= $modulo['total_aulas'];
                    $modulo['percentual_conclusao'] = round(($aulasAssistidasModulo / $modulo['total_aulas']) * 100, 2);
                }
            }
            
            // Verificar se quiz foi respondido (se houver quiz e se estiver inscrito)
            $quizRespondido = false;
            $temQuiz = false;
            if ($estaInscrito && isset($inscricao['id'])) {
                $inscricaoId = (int)$inscricao['id'];
                
                try {
                    // Verificar se há perguntas no quiz
                    $sqlTotalPerguntas = "SELECT COUNT(*) as total
                                          FROM formacao_quiz_pergunta 
                                          WHERE formacao_id = :formacao_id 
                                          AND deleted_at IS NULL";
                    $stmtTotalPerguntas = $pdo->prepare($sqlTotalPerguntas);
                    $stmtTotalPerguntas->execute(['formacao_id' => $formacaoId]);
                    $totalPerguntas = $stmtTotalPerguntas->fetch(PDO::FETCH_ASSOC);
                    $totalPerguntasQuiz = (int)($totalPerguntas['total'] ?? 0);
                    $temQuiz = $totalPerguntasQuiz > 0;
                    
                    if ($temQuiz) {
                        // Verificar se todas as perguntas foram respondidas
                        $sqlRespostas = "SELECT COUNT(DISTINCT pergunta_id) as total_respondidas
                                        FROM formacao_respostas 
                                        WHERE formacao_id = :formacao_id 
                                        AND inscricao_id = :inscricao_id 
                                        AND deleted_at IS NULL";
                        $stmtRespostas = $pdo->prepare($sqlRespostas);
                        $stmtRespostas->execute([
                            'formacao_id' => $formacaoId, 
                            'inscricao_id' => $inscricaoId
                        ]);
                        $resultadoRespostas = $stmtRespostas->fetch(PDO::FETCH_ASSOC);
                        $totalPerguntasRespondidas = (int)($resultadoRespostas['total_respondidas'] ?? 0);
                        
                        // Verificar se todas as perguntas foram respondidas E se atingiu o mínimo de acerto
                        $todasPerguntasRespondidas = $totalPerguntasRespondidas >= $totalPerguntasQuiz;
                        
                        if ($todasPerguntasRespondidas) {
                            // Buscar aproveitamento da inscrição e mínimo requerido da formação
                            $aproveitamento = isset($inscricao['aproveitamento']) ? (float)$inscricao['aproveitamento'] : null;
                            $minimoAcertoRequerido = (int)($formacao['minimo_acerto_requerido'] ?? 0);
                            
                            // Quiz foi respondido apenas se atingiu o mínimo de acerto
                            if ($aproveitamento !== null && $minimoAcertoRequerido > 0) {
                                $quizRespondido = $aproveitamento >= $minimoAcertoRequerido;
                            } else if ($minimoAcertoRequerido == 0) {
                                // Se não há mínimo definido, considerar respondido se todas as perguntas foram respondidas
                                $quizRespondido = true;
                            } else {
                                // Se não há aproveitamento calculado ainda, não está respondido
                                $quizRespondido = false;
                            }
                        } else {
                            $quizRespondido = false;
                        }
                    }
                } catch (Exception $e) {
                    error_log('Erro ao verificar quiz respondido no conteudo: ' . $e->getMessage());
                    $quizRespondido = false;
                    $temQuiz = false;
                }
            }
            
            // Calcular duração dinamicamente
            $formacao['duracao'] = $this->calcularDuracaoFormacao($formacaoId);
            
            // Adicionar valor_a_ganhar após recompensa_moeda
            $formacao['valor_a_ganhar'] = (int)(isset($formacao['recompensa_valor']) ? $formacao['recompensa_valor'] : 0);
            
            // Processar imagem com URL completa
            $imagemUrl = null;
            if (!empty($formacao['imagem'])) {
                require_once __DIR__ . '/../helpers/UrlHelper.php';
                $imagemUrl = UrlHelper::construirUrlCompleta($request, $formacao['imagem']);
            }
            $formacao['imagem_url'] = $imagemUrl;
            
            // Verificar se formação está concluída e certificado disponível
            // Certificado só disponível se: progresso_atual >= progresso_total E (não tem quiz OU quiz foi respondido)
            $certificadoDisponivel = false;
            $certificadoUrl = null;
            if ($estaInscrito && isset($inscricao['id'])) {
                $progressoAtual = (int)($inscricao['progresso_atual'] ?? 0);
                $progressoTotal = (int)($inscricao['progresso_total'] ?? 0);
                
                // Verificar se progresso está completo
                $progressoCompleto = $progressoTotal > 0 && $progressoAtual >= $progressoTotal;
                
                if ($progressoCompleto) {
                    // Se tem quiz, precisa ter respondido. Se não tem quiz, só precisa do progresso completo
                    if ($temQuiz) {
                        $certificadoDisponivel = $quizRespondido;
                    } else {
                        // Sem quiz, progresso completo já é suficiente
                        $certificadoDisponivel = true;
                    }
                }
                
                if ($certificadoDisponivel) {
                    require_once __DIR__ . '/../helpers/UrlHelper.php';
                    $certificadoUrl = UrlHelper::construirUrlCompleta($request, '/api/formacoes/' . $formacaoId . '/certificado/download?usuario_id=' . $usuarioId);
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'formacao' => $formacao,
                    'modulos' => $modulos,
                    'inscricao' => $inscricao ? $inscricao : null,
                    'esta_inscrito' => $estaInscrito,
                    'tem_quiz' => $temQuiz,
                    'quiz_respondido' => $quizRespondido,
                    'certificado_disponivel' => $certificadoDisponivel,
                    'certificado_url' => $certificadoUrl
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar conteúdo da formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar conteúdo da formação'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Retorna detalhes completos de uma formação (mantido para compatibilidade)
     * GET /api/formacao/{id}
     * 
     * @deprecated Use /api/formacoes/{id}/conteudo
     */
    public function detalhes($request, $response, $args)
    {
        return $this->conteudo($request, $response, $args);
    }

    /**
     * Retorna as perguntas do quiz de uma formação
     * GET /api/formacoes/{id}/quiz
     * Similar a /api/quiz/{id}/perguntas
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function quiz($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se está publicado
            if ($formacao['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não está disponível'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar permissão por operador
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Verificar acesso - SOMENTE se a formação e usuário tem operadores definidos
            if (!empty($operadoresIds) && !empty($formacao['operadores_ids'])) {
                $temAcesso = false;
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $formacao['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Esta formação não está disponível para seu operador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Verificar se usuário está inscrito
            $sqlInscricao = "SELECT id, status, progresso_atual, progresso_total, aproveitamento 
                            FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id AND deleted_at IS NULL
                            LIMIT 1";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            $estaInscrito = $inscricao !== false;
            $inscricaoId = $estaInscrito && isset($inscricao['id']) ? (int)$inscricao['id'] : null;
            
            // Buscar perguntas do quiz
            $perguntas = $formacaoModel->buscarPerguntasQuiz($formacaoId);
            
            // Processar perguntas (similar ao QuizController)
            foreach ($perguntas as &$pergunta) {
                // Criar array com todas as opções
                $opcoes = [];
                if (!empty($pergunta['opcoes_erradas']) && is_array($pergunta['opcoes_erradas'])) {
                    $opcoes = $pergunta['opcoes_erradas'];
                }
                $respostaCorreta = !empty($pergunta['resposta_correta']) ? $pergunta['resposta_correta'] : null;
                
                // Obter posição da resposta correta (0 = primeira posição)
                $posicaoCorreta = isset($pergunta['posicao_resposta_correta']) ? (int)$pergunta['posicao_resposta_correta'] : 0;
                
                // Inserir resposta correta na posição especificada em vez de embaralhar
                if ($respostaCorreta !== null) {
                    // Garantir que a posição está dentro dos limites
                    $totalOpcoes = count($opcoes) + 1;
                    if ($posicaoCorreta < 0) $posicaoCorreta = 0;
                    if ($posicaoCorreta >= $totalOpcoes) $posicaoCorreta = $totalOpcoes - 1;
                    
                    // Inserir resposta correta na posição especificada
                    array_splice($opcoes, $posicaoCorreta, 0, $respostaCorreta);
                }
                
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
            $quizRespondido = false;
            if ($estaInscrito && $inscricaoId) {
                try {
                    // Verificar se há perguntas no quiz
                    $sqlTotalPerguntas = "SELECT COUNT(*) as total
                                          FROM formacao_quiz_pergunta 
                                          WHERE formacao_id = :formacao_id 
                                          AND deleted_at IS NULL";
                    $stmtTotalPerguntas = $pdo->prepare($sqlTotalPerguntas);
                    $stmtTotalPerguntas->execute(['formacao_id' => $formacaoId]);
                    $totalPerguntas = $stmtTotalPerguntas->fetch(PDO::FETCH_ASSOC);
                    $totalPerguntasQuiz = (int)($totalPerguntas['total'] ?? 0);
                    
                    if ($totalPerguntasQuiz > 0) {
                        // Verificar se todas as perguntas foram respondidas
                        $sqlRespostas = "SELECT COUNT(DISTINCT pergunta_id) as total_respondidas
                                        FROM formacao_respostas 
                                        WHERE formacao_id = :formacao_id 
                                        AND inscricao_id = :inscricao_id 
                                        AND deleted_at IS NULL";
                        $stmtRespostas = $pdo->prepare($sqlRespostas);
                        $stmtRespostas->execute([
                            'formacao_id' => $formacaoId, 
                            'inscricao_id' => $inscricaoId
                        ]);
                        $resultadoRespostas = $stmtRespostas->fetch(PDO::FETCH_ASSOC);
                        $totalPerguntasRespondidas = (int)($resultadoRespostas['total_respondidas'] ?? 0);
                        
                        // Verificar se todas as perguntas foram respondidas E se atingiu o mínimo de acerto
                        $todasPerguntasRespondidas = $totalPerguntasRespondidas >= $totalPerguntasQuiz;
                        
                        if ($todasPerguntasRespondidas) {
                            // Buscar aproveitamento da inscrição e mínimo requerido da formação
                            $aproveitamento = isset($inscricao['aproveitamento']) ? (float)$inscricao['aproveitamento'] : null;
                            $minimoAcertoRequerido = (int)($formacao['minimo_acerto_requerido'] ?? 0);
                            
                            // Quiz foi respondido apenas se atingiu o mínimo de acerto
                            if ($aproveitamento !== null && $minimoAcertoRequerido > 0) {
                                $quizRespondido = $aproveitamento >= $minimoAcertoRequerido;
                            } else if ($minimoAcertoRequerido == 0) {
                                // Se não há mínimo definido, considerar respondido se todas as perguntas foram respondidas
                                $quizRespondido = true;
                            } else {
                                // Se não há aproveitamento calculado ainda, não está respondido
                                $quizRespondido = false;
                            }
                        } else {
                            $quizRespondido = false;
                        }
                    }
                } catch (Exception $e) {
                    error_log('Erro ao verificar quiz respondido: ' . $e->getMessage());
                    $quizRespondido = false;
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'formacao_id' => $formacao['id'],
                    'formacao_nome' => $formacao['nome'],
                    'esta_inscrito' => $estaInscrito,
                    'respondido' => $quizRespondido,
                    'total_perguntas' => count($perguntas),
                    'perguntas' => $perguntas
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar quiz da formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar quiz da formação'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Recebe e grava respostas do quiz de uma formação
     * POST /api/formacoes/{id}/quiz/responder
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function responderQuiz($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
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
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Verificar se formação existe e está publicada
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if ($formacao['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não está disponível'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar permissão por operador
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Verificar acesso - SOMENTE se a formação e usuário tem operadores definidos
            if (!empty($operadoresIds) && !empty($formacao['operadores_ids'])) {
                $temAcesso = false;
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $formacao['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Esta formação não está disponível para seu operador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Verificar se usuário está inscrito
            $sqlInscricao = "SELECT id, status, progresso_atual, progresso_total 
                            FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id AND deleted_at IS NULL
                            LIMIT 1";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            
            if (!$inscricao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você precisa estar inscrito na formação para responder o quiz'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $inscricaoId = (int)$inscricao['id'];
            $progressoAtual = (int)$inscricao['progresso_atual'];
            $progressoTotal = (int)$inscricao['progresso_total'];
            
            // Verificar se progresso está completo (necessário para fazer o quiz)
            if ($progressoTotal > 0 && $progressoAtual < $progressoTotal) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você precisa concluir todas as aulas antes de responder o quiz'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se há quiz disponível
            $perguntas = $formacaoModel->buscarPerguntasQuiz($formacaoId);
            if (empty($perguntas)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Esta formação não possui quiz disponível'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar minimo_acerto_requerido da formação
            $minimoAcertoRequerido = (int)($formacao['minimo_acerto_requerido'] ?? 0);
            
            // Validar que todas as perguntas foram respondidas
            $perguntasIds = array_column($perguntas, 'id');
            $respostasRecebidas = array_keys($body['respostas']);
            
            foreach ($perguntasIds as $perguntaId) {
                if (!isset($body['respostas'][$perguntaId]) || trim($body['respostas'][$perguntaId]) === '') {
                    $pergunta = array_filter($perguntas, function($p) use ($perguntaId) {
                        return (int)$p['id'] === (int)$perguntaId;
                    });
                    $pergunta = reset($pergunta);
                    $perguntaTexto = $pergunta ? $pergunta['pergunta'] : 'Pergunta #' . $perguntaId;
                    
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'A pergunta "' . $perguntaTexto . '" é obrigatória'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Iniciar transação
            $pdo->beginTransaction();
            
            try {
                $totalPerguntas = 0;
                $totalCorretas = 0;
                $pontuacaoTotal = 0;
                
                // Processar cada resposta usando INSERT ... ON DUPLICATE KEY UPDATE
                foreach ($perguntas as $pergunta) {
                    $perguntaId = (int)$pergunta['id'];
                    $respostaUsuario = trim($body['respostas'][$perguntaId]);
                    $respostaCorreta = trim($pergunta['resposta_correta'] ?? '');
                    
                    // Verificar se está correta (comparação case-insensitive)
                    $correta = !empty($respostaCorreta) && strcasecmp($respostaUsuario, $respostaCorreta) === 0;
                    
                    // Calcular pontuação (100 pontos por pergunta correta, 0 por errada)
                    $pontuacao = $correta ? 100 : 0;
                    
                    if ($correta) {
                        $totalCorretas++;
                    }
                    $totalPerguntas++;
                    $pontuacaoTotal += $pontuacao;
                    
                    // Verificar se já existe resposta para esta pergunta
                    $sqlCheck = "SELECT id FROM formacao_respostas 
                                WHERE formacao_id = :formacao_id 
                                AND inscricao_id = :inscricao_id 
                                AND pergunta_id = :pergunta_id 
                                AND deleted_at IS NULL
                                LIMIT 1";
                    $stmtCheck = $pdo->prepare($sqlCheck);
                    $stmtCheck->execute([
                        'formacao_id' => $formacaoId,
                        'inscricao_id' => $inscricaoId,
                        'pergunta_id' => $perguntaId
                    ]);
                    $respostaExistente = $stmtCheck->fetch(PDO::FETCH_ASSOC);
                    
                    if ($respostaExistente) {
                        // Atualizar resposta existente
                        $sqlUpdate = "UPDATE formacao_respostas 
                                     SET resposta_texto = :resposta_texto,
                                         correta = :correta,
                                         pontuacao = :pontuacao,
                                         updated_at = CURRENT_TIMESTAMP,
                                         deleted_at = NULL
                                     WHERE id = :id";
                        $stmtUpdate = $pdo->prepare($sqlUpdate);
                        $stmtUpdate->execute([
                            'id' => (int)$respostaExistente['id'],
                            'resposta_texto' => $respostaUsuario,
                            'correta' => $correta ? 1 : 0,
                            'pontuacao' => $pontuacao
                        ]);
                    } else {
                        // Inserir nova resposta
                        $sqlInsert = "INSERT INTO formacao_respostas 
                                     (formacao_id, inscricao_id, pergunta_id, resposta_texto, correta, pontuacao) 
                                     VALUES (:formacao_id, :inscricao_id, :pergunta_id, :resposta_texto, :correta, :pontuacao)";
                        $stmtInsert = $pdo->prepare($sqlInsert);
                        $stmtInsert->execute([
                            'formacao_id' => $formacaoId,
                            'inscricao_id' => $inscricaoId,
                            'pergunta_id' => $perguntaId,
                            'resposta_texto' => $respostaUsuario,
                            'correta' => $correta ? 1 : 0,
                            'pontuacao' => $pontuacao
                        ]);
                    }
                }
                
                // Calcular aproveitamento (percentual de acertos)
                $aproveitamento = $totalPerguntas > 0 ? ($totalCorretas / $totalPerguntas) * 100 : 0;
                $aproveitamento = round($aproveitamento, 2);
                
                // Verificar se atingiu o mínimo de acerto requerido
                $atingiuMinimo = $minimoAcertoRequerido > 0 ? $aproveitamento >= $minimoAcertoRequerido : true;
                
                // Atualizar aproveitamento na inscrição
                $sqlUpdateInscricao = "UPDATE formacao_inscricao 
                                     SET aproveitamento = :aproveitamento,
                                         updated_at = CURRENT_TIMESTAMP";
                
                // Só atualizar status para 'concluido' se:
                // 1. Progresso completo (progresso_atual >= progresso_total)
                // 2. Atingiu o mínimo de acerto requerido
                if ($progressoTotal > 0 && $progressoAtual >= $progressoTotal && $atingiuMinimo) {
                    $sqlUpdateInscricao .= ", status = 'concluido'";
                } else if ($progressoTotal > 0 && $progressoAtual >= $progressoTotal && !$atingiuMinimo) {
                    // Se progresso completo mas não atingiu mínimo, manter como 'avaliacao' para permitir nova tentativa
                    $sqlUpdateInscricao .= ", status = 'avaliacao'";
                }
                
                $sqlUpdateInscricao .= " WHERE id = :inscricao_id";
                
                $stmtUpdateInscricao = $pdo->prepare($sqlUpdateInscricao);
                $stmtUpdateInscricao->execute([
                    'aproveitamento' => $aproveitamento,
                    'inscricao_id' => $inscricaoId
                ]);
                
                $pdo->commit();
                
                // Aplicar recompensas do quiz se atingiu o mínimo necessário
                if ($atingiuMinimo) {
                    $usuarioTipo = $request->getAttribute('usuario_tipo');
                    
                    // Verificar se já aplicou pontos do quiz (evitar duplicação)
                    $referenciaQuiz = 'formacao_quiz_conclusao_' . $inscricaoId;
                    $sqlVerificarPontosQuiz = "SELECT id FROM transacoes_moedas 
                                              WHERE usuario_id = :usuario_id 
                                              AND tipo = 'ganho' 
                                              AND referencia LIKE :referencia 
                                              LIMIT 1";
                    $stmtVerificarPontosQuiz = $pdo->prepare($sqlVerificarPontosQuiz);
                    $stmtVerificarPontosQuiz->execute([
                        'usuario_id' => $usuarioId,
                        'referencia' => '%' . $referenciaQuiz . '%'
                    ]);
                    $pontosQuizJaAplicados = $stmtVerificarPontosQuiz->fetch();
                    
                    // Aplicar pontos do quiz apenas se ainda não foram aplicados
                    if (!$pontosQuizJaAplicados) {
                        $pontos = [];
                        
                        // Aplicar pontos do quiz (valor_maximo_ganhar e recompensa_moeda_quiz)
                        // Mapeamento correto: ouro → estrela, prata → diamante
                        if (isset($formacao['valor_maximo_ganhar']) && $formacao['valor_maximo_ganhar'] > 0) {
                            $moedaTipo = $formacao['recompensa_moeda_quiz'] ?? null;
                            if ($moedaTipo === 'ouro') {
                                $pontos['estrela'] = (int)$formacao['valor_maximo_ganhar'];
                            } elseif ($moedaTipo === 'prata') {
                                $pontos['diamante'] = (int)$formacao['valor_maximo_ganhar'];
                            } elseif ($moedaTipo === 'ouro_prata') {
                                $pontos['estrela'] = (int)$formacao['valor_maximo_ganhar'];
                                $pontos['diamante'] = (int)$formacao['valor_maximo_ganhar'];
                            }
                        }
                        
                        // Aplicar pontos do quiz se houver recompensa configurada
                        if (!empty($pontos)) {
                            require_once __DIR__ . '/../helpers/PontosHelper.php';
                            PontosHelper::aplicarPontos($usuarioId, $usuarioTipo, $pontos, array(
                                'categoria' => 'formacao',
                                'titulo' => 'Quiz Aprovado!',
                                'descricao' => 'Parabéns! Você aprovou o quiz da formação: ' . ($formacao['nome'] ?? 'Formação #' . $formacaoId) . ' (Aproveitamento: ' . round($aproveitamento, 2) . '%)',
                                'referencia' => $referenciaQuiz
                            ));
                        }
                    }
                    
                    // Verificar se tudo foi concluído (formação + quiz) e aplicar XP
                    // XP só deve ser aplicado quando todos os módulos foram concluídos E o quiz foi aprovado
                    $statusAtualizado = 'concluido';
                    
                    // Verificar se todos os módulos foram concluídos (progresso completo)
                    if ($progressoTotal > 0 && $progressoAtual >= $progressoTotal) {
                        $referenciaXp = 'formacao_xp_completa_' . $inscricaoId;
                        
                        // Verificar se já aplicou XP (evitar duplicação)
                        $sqlVerificarXp = "SELECT id FROM transacoes_moedas 
                                          WHERE usuario_id = :usuario_id 
                                          AND tipo = 'ganho' 
                                          AND referencia LIKE :referencia 
                                          LIMIT 1";
                        $stmtVerificarXp = $pdo->prepare($sqlVerificarXp);
                        $stmtVerificarXp->execute([
                            'usuario_id' => $usuarioId,
                            'referencia' => '%' . $referenciaXp . '%'
                        ]);
                        $xpJaAplicado = $stmtVerificarXp->fetch();
                        
                        // Aplicar XP da configuração apenas quando tudo estiver concluído (módulos + quiz)
                        if (!$xpJaAplicado) {
                            require_once __DIR__ . '/../models/XpGainRule.php';
                            $xpGainRuleModel = new XpGainRule();
                            $xpAmount = $xpGainRuleModel->buscarXpPorAtividade('Conclusão da Formação');
                            
                            if ($xpAmount > 0) {
                                $pontosXp = array('pontuacao' => $xpAmount);
                                require_once __DIR__ . '/../helpers/PontosHelper.php';
                                PontosHelper::aplicarPontos($usuarioId, $usuarioTipo, $pontosXp, array(
                                    'categoria' => 'formacao',
                                    'titulo' => 'Formação Completa!',
                                    'descricao' => 'Parabéns! Você concluiu completamente a formação: ' . ($formacao['nome'] ?? 'Formação #' . $formacaoId),
                                    'referencia' => $referenciaXp
                                ));
                            }
                        }
                    }
                } else {
                    // Determinar status atualizado
                    $statusAtualizado = 'avaliacao';
                }
                
                // Se não atingiu o mínimo, retornar success: false mas com status 200
                $response->getBody()->write(json_encode([
                    'success' => $atingiuMinimo,
                    'message' => $atingiuMinimo 
                        ? 'Respostas enviadas com sucesso. Parabéns, você atingiu o mínimo necessário!' 
                        : 'Respostas enviadas. Você ainda não atingiu o mínimo necessário. Pode tentar novamente.',
                    'data' => [
                        'formacao_id' => $formacaoId,
                        'inscricao_id' => $inscricaoId,
                        'total_perguntas' => $totalPerguntas,
                        'total_corretas' => $totalCorretas,
                        'aproveitamento' => $aproveitamento,
                        'pontuacao_total' => $pontuacaoTotal,
                        'minimo_acerto_requerido' => $minimoAcertoRequerido,
                        'atingiu_minimo' => $atingiuMinimo,
                        'status_atualizado' => $statusAtualizado
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
                // Sempre retornar status 200, independente de ter atingido o mínimo ou não
                return $response->withStatus(200)->withHeader('Content-Type', 'application/json; charset=utf-8');
                
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            
        } catch (Exception $e) {
            error_log('Erro ao gravar respostas do quiz de formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao gravar respostas'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista formações concluídas com status de quiz
     * GET /api/formacao/concluidas
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function concluidas($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Obter operadores do usuário
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            $pdo = getDatabase();
            
            // Buscar inscrições concluídas ou em avaliação (que possuem quiz)
            $where = [
                'fi.usuario_id = :usuario_id',
                'fi.deleted_at IS NULL',
                'f.deleted_at IS NULL',
                'f.status = :status',
                'f.quiz_disponivel = 1'
            ];
            $params = [
                'usuario_id' => $usuarioId,
                'status' => 'publicado'
            ];
            
            // Filtrar por operadores se o usuário tiver operadores definidos
            if (!empty($operadoresIds)) {
                $placeholders = [];
                foreach ($operadoresIds as $idx => $operadorId) {
                    $key = 'operador_' . $idx;
                    $placeholders[] = ':' . $key;
                    $params[$key] = $operadorId;
                }
                $where[] = '(f.operadores IS NULL OR f.operadores = "" OR JSON_CONTAINS(f.operadores, JSON_ARRAY(' . implode(',', $placeholders) . ')))';
            }
            
            $whereClause = implode(' AND ', $where);
            
            $sql = "SELECT 
                        f.id,
                        f.nome,
                        f.minimo_acerto_requerido,
                        fi.id as inscricao_id,
                        fi.status as inscricao_status,
                        fi.aproveitamento,
                        fi.created_at as inscricao_data,
                        fi.updated_at as concluido_em
                    FROM formacao_inscricao fi
                    INNER JOIN formacao f ON fi.formacao_id = f.id
                    WHERE $whereClause
                    AND fi.status IN ('avaliacao', 'concluido')
                    ORDER BY fi.updated_at DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $inscricoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Para cada inscrição, verificar se quiz foi respondido
            foreach ($inscricoes as &$inscricao) {
                $formacaoId = (int)$inscricao['id'];
                
                // Verificar se quiz foi respondido
                $quizRespondido = false;
                $quizAproveitamento = null;
                try {
                    $sqlQuiz = "SELECT id, aproveitamento, created_at 
                               FROM formacao_quiz_resposta 
                               WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id 
                               AND deleted_at IS NULL 
                               ORDER BY created_at DESC LIMIT 1";
                    $stmtQuiz = $pdo->prepare($sqlQuiz);
                    $stmtQuiz->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
                    $quizResposta = $stmtQuiz->fetch(PDO::FETCH_ASSOC);
                    
                    if ($quizResposta) {
                        $quizRespondido = true;
                        $quizAproveitamento = isset($quizResposta['aproveitamento']) ? (float)$quizResposta['aproveitamento'] : null;
                    }
                } catch (Exception $e) {
                    // Se a tabela não existir, considerar como não respondido
                    $quizRespondido = false;
                }
                
                $inscricao['quiz_respondido'] = $quizRespondido;
                $inscricao['quiz_aproveitamento'] = $quizAproveitamento;
                $inscricao['pode_fazer_quiz'] = $inscricao['inscricao_status'] === 'avaliacao' || $inscricao['inscricao_status'] === 'concluido';
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $inscricoes
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar formações concluídas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar formações concluídas'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista categorias de formação que possuem formações publicadas
     * GET /api/formacao/categorias
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listarCategorias($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Obter operadores do usuário
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Buscar todas as formações com status publicado usando a mesma lógica de disponiveis
            $filtros = ['status' => 'publicado'];
            if (!empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
            
            $resultado = $formacaoModel->listar($filtros, 1, 1000);
            $formacoes = $resultado['dados'];
            
            // Filtrar por operadores no PHP (se necessário) - mesma lógica de disponiveis
            if (!empty($operadoresIds) && !empty($formacoes)) {
                $formacoes = array_filter($formacoes, function($formacao) use ($operadoresIds) {
                    if (empty($formacao['operadores_ids'])) {
                        return true;
                    }
                    foreach ($operadoresIds as $operadorId) {
                        if (in_array($operadorId, $formacao['operadores_ids'])) {
                            return true;
                        }
                    }
                    return false;
                });
                $formacoes = array_values($formacoes);
            }
            
            // Verificar quais formações o usuário já está inscrito
            $formacaoIds = array_column($formacoes, 'id');
            $inscritos = [];
            if (!empty($formacaoIds)) {
                $placeholders = implode(',', array_fill(0, count($formacaoIds), '?'));
                $sqlInscritos = "SELECT formacao_id FROM formacao_inscricao 
                                WHERE formacao_id IN ($placeholders) AND usuario_id = ? AND deleted_at IS NULL";
                $stmtInscritos = $pdo->prepare($sqlInscritos);
                $stmtInscritos->execute(array_merge($formacaoIds, [$usuarioId]));
                $inscritos = array_column($stmtInscritos->fetchAll(PDO::FETCH_ASSOC), 'formacao_id');
            }
            
            // Extrair categorias únicas das formações disponíveis (não inscritas)
            $categoriasMap = [];
            foreach ($formacoes as $formacao) {
                // Apenas formações não inscritas
                if (!in_array($formacao['id'], $inscritos)) {
                    $categoriaId = $formacao['categoria_id'] ?? null;
                    $categoriaNome = $formacao['categoria_nome'] ?? null;
                    
                    if ($categoriaId !== null && $categoriaNome !== null) {
                        // Usar ID como chave para evitar duplicatas
                        if (!isset($categoriasMap[$categoriaId])) {
                            $categoriasMap[$categoriaId] = [
                                'id' => (int)$categoriaId,
                                'nome' => $categoriaNome
                            ];
                        }
                    }
                }
            }
            
            // Converter para array indexado e ordenar por nome
            $categorias = array_values($categoriasMap);
            usort($categorias, function($a, $b) {
                return strcmp($a['nome'], $b['nome']);
            });
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $categorias
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar categorias de formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar categorias'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista formações disponíveis para inscrição (não inscritas)
     * GET /api/formacoes/disponiveis
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function disponiveis($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Obter operadores do usuário
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Buscar todas as formações com status publicado
            $filtros = ['status' => 'publicado'];
            if (!empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
            
            $resultado = $formacaoModel->listar($filtros, 1, 1000);
            $formacoes = $resultado['dados'];
            
            // Filtrar por operadores no PHP (se necessário)
            if (!empty($operadoresIds) && !empty($formacoes)) {
                $formacoes = array_filter($formacoes, function($formacao) use ($operadoresIds) {
                    if (empty($formacao['operadores_ids'])) {
                        return true;
                    }
                    foreach ($operadoresIds as $operadorId) {
                        if (in_array($operadorId, $formacao['operadores_ids'])) {
                            return true;
                        }
                    }
                    return false;
                });
                $formacoes = array_values($formacoes);
            }
            
            // Verificar quais formações o usuário já está inscrito
            $formacaoIds = array_column($formacoes, 'id');
            $inscritos = [];
            if (!empty($formacaoIds)) {
                $placeholders = implode(',', array_fill(0, count($formacaoIds), '?'));
                $sqlInscritos = "SELECT formacao_id FROM formacao_inscricao 
                                WHERE formacao_id IN ($placeholders) AND usuario_id = ? AND deleted_at IS NULL";
                $stmtInscritos = $pdo->prepare($sqlInscritos);
                $stmtInscritos->execute(array_merge($formacaoIds, [$usuarioId]));
                $inscritos = array_column($stmtInscritos->fetchAll(PDO::FETCH_ASSOC), 'formacao_id');
            }
            
            // Filtrar apenas formações NÃO inscritas e montar resposta enriquecida
            $disponiveis = [];
            foreach ($formacoes as $formacao) {
                if (!in_array($formacao['id'], $inscritos)) {
                    // Calcular duração dinamicamente
                    $duracao = $this->calcularDuracaoFormacao((int)$formacao['id']);
                    
                    // Processar imagem com URL completa
                    $imagemUrl = null;
                    if (!empty($formacao['imagem'])) {
                        $imagemUrl = UrlHelper::construirUrlCompleta($request, $formacao['imagem']);
                    }
                    
                    $disponiveis[] = [
                        'id' => (int)$formacao['id'],
                        'nome' => $formacao['nome'],
                        'categoria_id' => $formacao['categoria_id'] !== null ? (int)$formacao['categoria_id'] : null,
                        'categoria_nome' => $formacao['categoria_nome'] ?? null,
                        'imagem_url' => $imagemUrl,
                        'data_expiracao' => $formacao['data_expiracao'],
                        'duracao' => $duracao,
                        'recompensa_moeda' => $formacao['recompensa_moeda'] ?? null,
                        'valor_a_ganhar' => (int)($formacao['recompensa_valor'] ?? 0),
                        'valor_maximo_ganhar' => (int)($formacao['valor_maximo_ganhar'] ?? 0),
                        'minimo_acerto_requerido' => (int)($formacao['minimo_acerto_requerido'] ?? 0),
                        'prazo_resposta' => (int)($formacao['prazo_resposta'] ?? 0),
                        'created_at' => $formacao['created_at'] ?? null
                    ];
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $disponiveis
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar formações disponíveis: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar formações disponíveis'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista formações nas quais o usuário está inscrito
     * GET /api/formacoes/meus-cursos
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function meusCursos($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            
            $pdo = getDatabase();
            
            // Buscar inscrições do usuário com dados da formação
            // Se o usuário está inscrito, ele deve ver a formação independentemente dos operadores
            $sql = "SELECT 
                        f.id,
                        f.nome,
                        f.categoria_id,
                        f.imagem,
                        f.recompensa_moeda,
                        f.recompensa_valor,
                        f.minimo_acerto_requerido,
                        fi.id as inscricao_id,
                        fi.status as status_inscricao,
                        fi.progresso_atual,
                        fi.progresso_total,
                        fi.aproveitamento,
                        fi.created_at as inscricao_data,
                        (SELECT cf.nome 
                         FROM categorias_formacao cf 
                         WHERE cf.id = f.categoria_id 
                         LIMIT 1) as categoria_nome
                    FROM formacao_inscricao fi
                    INNER JOIN formacao f ON fi.formacao_id = f.id
                    WHERE fi.usuario_id = :usuario_id
                        AND fi.deleted_at IS NULL
                        AND f.deleted_at IS NULL
                        AND f.status = :status
                    ORDER BY fi.updated_at DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'usuario_id' => $usuarioId,
                'status' => 'publicado'
            ]);
            $inscricoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Formatar resposta
            $meusCursos = [];
            foreach ($inscricoes as $inscricao) {
                $progressoTotalArmazenado = (int)$inscricao['progresso_total'];
                $progressoAtual = (int)$inscricao['progresso_atual'];
                $formacaoId = (int)$inscricao['id'];
                $inscricaoId = (int)$inscricao['inscricao_id'];
                
                // Sempre calcular progresso_total dinamicamente para garantir que está atualizado
                // (caso novas aulas sejam adicionadas após a inscrição)
                $sqlTotalAulas = "SELECT COUNT(*) as total
                                FROM formacao_aula fa
                                INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                                WHERE fm.formacao_id = :formacao_id 
                                AND fa.deleted_at IS NULL 
                                AND fm.deleted_at IS NULL";
                $stmtTotalAulas = $pdo->prepare($sqlTotalAulas);
                $stmtTotalAulas->execute(['formacao_id' => $formacaoId]);
                $resultadoTotalAulas = $stmtTotalAulas->fetch();
                $progressoTotal = (int)($resultadoTotalAulas['total'] ?? 0);
                
                // Se o valor calculado for diferente do armazenado, atualizar no banco
                if ($progressoTotal !== $progressoTotalArmazenado) {
                    $sqlUpdate = "UPDATE formacao_inscricao 
                                 SET progresso_total = :progresso_total 
                                 WHERE id = :inscricao_id";
                    $stmtUpdate = $pdo->prepare($sqlUpdate);
                    $stmtUpdate->execute([
                        'progresso_total' => $progressoTotal,
                        'inscricao_id' => $inscricaoId
                    ]);
                }
                
                // Calcular status dinamicamente
                // Lógica: 
                // - Se progresso_atual < progresso_total → "cursando"
                // - Se progresso_atual >= progresso_total E tem quiz E quiz NÃO respondido → "avaliacao"
                // - Se progresso_atual >= progresso_total E (não tem quiz OU quiz respondido) → "concluido"
                
                if ($progressoTotal > 0 && $progressoAtual < $progressoTotal) {
                    // Ainda está cursando
                    $statusCalculado = 'cursando';
                } else {
                    // Progresso completo - verificar se tem quiz e se foi respondido
                    $temQuiz = false;
                    $quizRespondido = false;
                    
                    try {
                        // Verificar se há perguntas no quiz
                        $sqlTotalPerguntas = "SELECT COUNT(*) as total
                                              FROM formacao_quiz_pergunta 
                                              WHERE formacao_id = :formacao_id 
                                              AND deleted_at IS NULL";
                        $stmtTotalPerguntas = $pdo->prepare($sqlTotalPerguntas);
                        $stmtTotalPerguntas->execute(['formacao_id' => $formacaoId]);
                        $totalPerguntas = $stmtTotalPerguntas->fetch(PDO::FETCH_ASSOC);
                        $totalPerguntasQuiz = (int)($totalPerguntas['total'] ?? 0);
                        $temQuiz = $totalPerguntasQuiz > 0;
                        
                        if ($temQuiz) {
                            // Verificar se todas as perguntas foram respondidas
                            $sqlRespostas = "SELECT COUNT(DISTINCT pergunta_id) as total_respondidas
                                            FROM formacao_respostas 
                                            WHERE formacao_id = :formacao_id 
                                            AND inscricao_id = :inscricao_id 
                                            AND deleted_at IS NULL";
                            $stmtRespostas = $pdo->prepare($sqlRespostas);
                            $stmtRespostas->execute([
                                'formacao_id' => $formacaoId, 
                                'inscricao_id' => $inscricaoId
                            ]);
                            $resultadoRespostas = $stmtRespostas->fetch(PDO::FETCH_ASSOC);
                            $totalPerguntasRespondidas = (int)($resultadoRespostas['total_respondidas'] ?? 0);
                            
                            // Verificar se todas as perguntas foram respondidas E se atingiu o mínimo de acerto
                            $todasPerguntasRespondidas = $totalPerguntasRespondidas >= $totalPerguntasQuiz;
                            
                            if ($todasPerguntasRespondidas) {
                                // Buscar aproveitamento da inscrição e mínimo requerido da formação
                                $aproveitamento = isset($inscricao['aproveitamento']) ? (float)$inscricao['aproveitamento'] : null;
                                $minimoAcertoRequerido = (int)($inscricao['minimo_acerto_requerido'] ?? 0);
                                
                                // Quiz foi respondido apenas se atingiu o mínimo de acerto
                                if ($aproveitamento !== null && $minimoAcertoRequerido > 0) {
                                    $quizRespondido = $aproveitamento >= $minimoAcertoRequerido;
                                } else if ($minimoAcertoRequerido == 0) {
                                    // Se não há mínimo definido, considerar respondido se todas as perguntas foram respondidas
                                    $quizRespondido = true;
                                } else {
                                    // Se não há aproveitamento calculado ainda, não está respondido
                                    $quizRespondido = false;
                                }
                            } else {
                                $quizRespondido = false;
                            }
                        }
                    } catch (Exception $e) {
                        error_log('Erro ao verificar quiz: ' . $e->getMessage());
                        $temQuiz = false;
                        $quizRespondido = false;
                    }
                    
                    // Determinar status final
                    if ($temQuiz && !$quizRespondido) {
                        // Tem quiz mas não foi respondido
                        $statusCalculado = 'avaliacao';
                    } else {
                        // Não tem quiz OU quiz foi respondido
                        $statusCalculado = 'concluido';
                    }
                }
                
                // Calcular duração dinamicamente
                $duracao = $this->calcularDuracaoFormacao($formacaoId);
                
                // Processar imagem com URL completa
                $imagemUrl = null;
                if (!empty($inscricao['imagem'])) {
                    $imagemUrl = UrlHelper::construirUrlCompleta($request, $inscricao['imagem']);
                }
                
                $meusCursos[] = [
                    'id' => $formacaoId,
                    'nome' => $inscricao['nome'],
                    'categoria_nome' => $inscricao['categoria_nome'] ?? null,
                    'imagem_url' => $imagemUrl,
                    'duracao' => $duracao,
                    'recompensa_moeda' => $inscricao['recompensa_moeda'] ?? null,
                    'valor_a_ganhar' => (int)($inscricao['recompensa_valor'] ?? 0),
                    'inscricao_id' => $inscricaoId,
                    'status' => $statusCalculado, // Usar status calculado dinamicamente
                    'progresso_atual' => $progressoAtual,
                    'progresso_total' => $progressoTotal,
                    'aproveitamento' => $inscricao['aproveitamento'] !== null ? (float)$inscricao['aproveitamento'] : null,
                    'inscricao_data' => $inscricao['inscricao_data']
                ];
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $meusCursos
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar meus cursos: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar meus cursos',
                'error' => $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Inscreve o usuário em uma formação
     * POST /api/formacoes/{id}/inscrever
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function inscrever($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Verificar se a formação existe e está publicada
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if ($formacao['status'] !== 'publicado') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não está disponível para inscrição'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar acesso por operador
            $operadoresIds = [];
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = [(int)$cliente['operador_id']];
                }
            } else {
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Verificar acesso - SOMENTE se a formação e usuário tem operadores definidos
            if (!empty($operadoresIds) && !empty($formacao['operadores_ids'])) {
                $temAcesso = false;
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $formacao['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
                
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Esta formação não está disponível para seu operador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Verificar se já está inscrito
            $sqlVerificar = "SELECT id FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id AND deleted_at IS NULL
                            LIMIT 1";
            $stmtVerificar = $pdo->prepare($sqlVerificar);
            $stmtVerificar->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
            $inscricaoExistente = $stmtVerificar->fetch();
            
            if ($inscricaoExistente) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você já está inscrito nesta formação'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar limite de inscrições (se aplicável)
            if ($formacao['limite_inscricoes'] > 0) {
                $sqlCount = "SELECT COUNT(*) as total FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND deleted_at IS NULL";
                $stmtCount = $pdo->prepare($sqlCount);
                $stmtCount->execute(['formacao_id' => $formacaoId]);
                $totalInscritos = (int)$stmtCount->fetch()['total'];
                
                if ($totalInscritos >= $formacao['limite_inscricoes']) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Limite de inscrições atingido para esta formação'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Calcular total de aulas da formação antes de criar a inscrição
            $sqlTotalAulas = "SELECT COUNT(*) as total
                            FROM formacao_aula fa
                            INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                            WHERE fm.formacao_id = :formacao_id 
                            AND fa.deleted_at IS NULL 
                            AND fm.deleted_at IS NULL";
            $stmtTotalAulas = $pdo->prepare($sqlTotalAulas);
            $stmtTotalAulas->execute(['formacao_id' => $formacaoId]);
            $resultadoTotalAulas = $stmtTotalAulas->fetch();
            $progressoTotal = (int)($resultadoTotalAulas['total'] ?? 0);
            
            // Criar inscrição
            $sqlInscricao = "INSERT INTO formacao_inscricao (formacao_id, usuario_id, status, progresso_atual, progresso_total) 
                            VALUES (:formacao_id, :usuario_id, 'cursando', 0, :progresso_total)";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute([
                'formacao_id' => $formacaoId,
                'usuario_id' => $usuarioId,
                'progresso_total' => $progressoTotal
            ]);
            
            $inscricaoId = (int)$pdo->lastInsertId();
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Inscrição realizada com sucesso',
                'data' => [
                    'inscricao_id' => $inscricaoId,
                    'formacao_id' => $formacaoId
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao inscrever em formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao realizar inscrição'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Marca uma aula como concluída
     * POST /api/formacoes/aula/{aula_id}/marcar-concluida
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function marcarAulaConcluida($request, $response, $args)
    {
        try {
            $aulaId = (int)$args['aula_id'];
            $usuarioId = $request->getAttribute('usuario_id');
            
            // Tentar pegar dados do body JSON
            $body = (string)$request->getBody();
            $dados = json_decode($body, true);
            
            // Se não conseguir parsear JSON, tentar parsedBody
            if (json_last_error() !== JSON_ERROR_NONE || empty($dados)) {
                $dados = $request->getParsedBody();
            }
            
            $tempoAssistido = isset($dados['tempo_assistido']) ? (int)$dados['tempo_assistido'] : 0;
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Buscar a aula e verificar se o usuário está inscrito na formação
            $sqlAula = "SELECT fa.id as aula_id, fm.formacao_id 
                       FROM formacao_aula fa
                       INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                       WHERE fa.id = :aula_id 
                       AND fa.deleted_at IS NULL 
                       AND fm.deleted_at IS NULL
                       LIMIT 1";
            $stmtAula = $pdo->prepare($sqlAula);
            $stmtAula->execute(['aula_id' => $aulaId]);
            $aula = $stmtAula->fetch(PDO::FETCH_ASSOC);
            
            if (!$aula) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Aula não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $formacaoId = (int)$aula['formacao_id'];
            
            // Buscar inscrição do usuário nesta formação
            $sqlInscricao = "SELECT id FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id 
                            AND usuario_id = :usuario_id 
                            AND deleted_at IS NULL 
                            LIMIT 1";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute([
                'formacao_id' => $formacaoId,
                'usuario_id' => $usuarioId
            ]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            
            if (!$inscricao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você não está inscrito nesta formação'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $inscricaoId = (int)$inscricao['id'];
            
            // Marcar aula como concluída usando o model
            $resultado = $formacaoModel->marcarAulaConcluida($inscricaoId, $aulaId, $tempoAssistido);
            
            if (!$resultado['success']) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => $resultado['message']
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar progresso atualizado da inscrição
            $sqlProgresso = "SELECT progresso_atual, progresso_total 
                            FROM formacao_inscricao 
                            WHERE id = :inscricao_id";
            $stmtProgresso = $pdo->prepare($sqlProgresso);
            $stmtProgresso->execute(['inscricao_id' => $inscricaoId]);
            $progresso = $stmtProgresso->fetch(PDO::FETCH_ASSOC);
            
            $progressoAtual = (int)$progresso['progresso_atual'];
            $progressoTotal = (int)$progresso['progresso_total'];
            
            // Verificar se TODOS os módulos foram concluídos e aplicar pontos da formação
            // (Aplicar apenas quando finalizar o último módulo, não ao concluir módulos individuais)
            $formacaoConcluida = false;
            if ($progressoTotal > 0 && $progressoAtual >= $progressoTotal) {
                $formacaoConcluida = $formacaoModel->verificarFormacaoConcluida($inscricaoId);
                
                // Aplicar pontos da formação apenas quando TODOS os módulos forem concluídos
                if ($formacaoConcluida) {
                    // Verificar se já aplicou pontos da conclusão de módulos (evitar duplicação)
                    $referenciaModulos = 'formacao_modulos_conclusao_' . $inscricaoId;
                    $sqlVerificarPontosModulos = "SELECT id FROM transacoes_moedas 
                                                  WHERE usuario_id = :usuario_id 
                                                  AND tipo = 'ganho' 
                                                  AND referencia LIKE :referencia 
                                                  LIMIT 1";
                    $stmtVerificarPontosModulos = $pdo->prepare($sqlVerificarPontosModulos);
                    $stmtVerificarPontosModulos->execute([
                        'usuario_id' => $usuarioId,
                        'referencia' => '%' . $referenciaModulos . '%'
                    ]);
                    $pontosModulosJaAplicados = $stmtVerificarPontosModulos->fetch();
                    
                    // Aplicar pontos da formação apenas se ainda não foram aplicados
                    if (!$pontosModulosJaAplicados) {
                        // Buscar dados da formação para obter recompensa
                        $formacao = $formacaoModel->buscarPorId($formacaoId);
                        
                        if ($formacao) {
                            $usuarioTipo = $request->getAttribute('usuario_tipo');
                            $pontos = array();
                            
                            // Moedas da formação (recompensa_valor e recompensa_moeda)
                            // Aplicar apenas quando finalizar TODOS os módulos
                            // Mapeamento correto: ouro → estrela, prata → diamante
                            if (isset($formacao['recompensa_valor']) && $formacao['recompensa_valor'] > 0) {
                                if (isset($formacao['recompensa_moeda']) && $formacao['recompensa_moeda'] === 'ouro') {
                                    $pontos['estrela'] = (int)$formacao['recompensa_valor'];
                                } elseif (isset($formacao['recompensa_moeda']) && $formacao['recompensa_moeda'] === 'prata') {
                                    $pontos['diamante'] = (int)$formacao['recompensa_valor'];
                                }
                            }
                            
                            // Aplicar pontos se houver recompensa configurada (NÃO aplicar XP ainda)
                            if (!empty($pontos)) {
                                require_once __DIR__ . '/../helpers/PontosHelper.php';
                                PontosHelper::aplicarPontos($usuarioId, $usuarioTipo, $pontos, array(
                                    'categoria' => 'formacao',
                                    'titulo' => 'Todos os Módulos Concluídos!',
                                    'descricao' => 'Parabéns! Você concluiu todos os módulos da formação: ' . ($formacao['nome'] ?? 'Formação #' . $formacaoId),
                                    'referencia' => $referenciaModulos
                                ));
                            }
                        }
                    }
                }
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => $resultado['message'],
                'data' => [
                    'aula_id' => $aulaId,
                    'inscricao_id' => $inscricaoId,
                    'progresso_atual' => $progressoAtual,
                    'progresso_total' => $progressoTotal,
                    'progresso_atualizado' => $resultado['progresso_atualizado'],
                    'formacao_concluida' => $formacaoConcluida
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao marcar aula como concluída: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao marcar aula como concluída'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Gera certificado PDF para formação concluída
     * GET /api/formacoes/{id}/certificado
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function gerarCertificado($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Buscar formação
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            if (!$formacao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação não encontrada'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar inscrição
            $sqlInscricao = "SELECT id, status, progresso_atual, progresso_total, updated_at 
                            FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id AND deleted_at IS NULL
                            LIMIT 1";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            
            if (!$inscricao) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Você não está inscrito nesta formação'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se está concluída
            $inscricaoId = (int)$inscricao['id'];
            $estaConcluida = $formacaoModel->verificarFormacaoConcluida($inscricaoId);
            
            if (!$estaConcluida) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Formação ainda não está concluída. É necessário concluir todas as aulas.'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar dados do usuário
            $nomeUsuario = '';
            if ($usuarioTipo === 'cliente') {
                require_once __DIR__ . '/../models/Cliente.php';
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente) {
                    $nomeUsuario = trim(($cliente['nome'] ?? '') . ' ' . ($cliente['apelido'] ?? ''));
                }
            } else {
                require_once __DIR__ . '/../models/Funcionario.php';
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario) {
                    $nomeUsuario = trim(($funcionario['nome'] ?? '') . ' ' . ($funcionario['apelido'] ?? ''));
                }
            }
            
            if (empty($nomeUsuario)) {
                $nomeUsuario = 'Usuário';
            }
            
            // Data de conclusão
            $dataConclusao = $inscricao['updated_at'] ? $inscricao['updated_at'] : date('Y-m-d H:i:s');
            
            // Gerar certificado usando helper
            require_once __DIR__ . '/../helpers/CertificadoHelper.php';
            
            // Tentar gerar PDF (requer FPDF ou similar)
            // Por enquanto, vou criar uma URL que retorna o PDF gerado dinamicamente
            // Ou podemos gerar e salvar o arquivo
            
            // Criar URL para download do certificado
            require_once __DIR__ . '/../helpers/UrlHelper.php';
            $certificadoUrl = UrlHelper::construirUrlCompleta($request, '/api/formacoes/' . $formacaoId . '/certificado/download?usuario_id=' . $usuarioId);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Certificado disponível',
                'data' => [
                    'certificado_url' => $certificadoUrl,
                    'formacao_id' => $formacaoId,
                    'formacao_nome' => $formacao['nome'],
                    'usuario_nome' => $nomeUsuario,
                    'data_conclusao' => date('d/m/Y', strtotime($dataConclusao))
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao gerar certificado: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao gerar certificado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
    
    /**
     * Faz download do certificado PDF
     * GET /api/formacoes/{id}/certificado/download
     * Endpoint público (não requer autenticação)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function downloadCertificado($request, $response, $args)
    {
        try {
            $formacaoId = (int)$args['id'];
            $queryParams = $request->getQueryParams();
            $usuarioId = isset($queryParams['usuario_id']) ? (int)$queryParams['usuario_id'] : null;
            
            if (!$usuarioId) {
                return $response->withStatus(400)->withHeader('Content-Type', 'text/plain')
                    ->getBody()->write('Parâmetro usuario_id é obrigatório');
            }
            
            $pdo = getDatabase();
            $formacaoModel = new Formacao();
            
            // Buscar formação
            $formacao = $formacaoModel->buscarPorId($formacaoId);
            if (!$formacao) {
                return $response->withStatus(404)->withHeader('Content-Type', 'text/plain')
                    ->getBody()->write('Formação não encontrada');
            }
            
            // Buscar inscrição e verificar se está concluída
            $sqlInscricao = "SELECT id, status, progresso_atual, progresso_total, updated_at 
                            FROM formacao_inscricao 
                            WHERE formacao_id = :formacao_id AND usuario_id = :usuario_id AND deleted_at IS NULL
                            LIMIT 1";
            $stmtInscricao = $pdo->prepare($sqlInscricao);
            $stmtInscricao->execute(['formacao_id' => $formacaoId, 'usuario_id' => $usuarioId]);
            $inscricao = $stmtInscricao->fetch(PDO::FETCH_ASSOC);
            
            if (!$inscricao) {
                return $response->withStatus(403)->withHeader('Content-Type', 'text/plain')
                    ->getBody()->write('Acesso negado');
            }
            
            $inscricaoId = (int)$inscricao['id'];
            $estaConcluida = $formacaoModel->verificarFormacaoConcluida($inscricaoId);
            
            if (!$estaConcluida) {
                return $response->withStatus(400)->withHeader('Content-Type', 'text/plain')
                    ->getBody()->write('Formação não concluída');
            }
            
            // Buscar dados do usuário
            $nomeUsuario = '';
            if ($usuarioTipo === 'cliente') {
                require_once __DIR__ . '/../models/Cliente.php';
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente) {
                    $nomeUsuario = trim(($cliente['nome'] ?? '') . ' ' . ($cliente['apelido'] ?? ''));
                }
            } else {
                require_once __DIR__ . '/../models/Funcionario.php';
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario) {
                    $nomeUsuario = trim(($funcionario['nome'] ?? '') . ' ' . ($funcionario['apelido'] ?? ''));
                }
            }
            
            if (empty($nomeUsuario)) {
                $nomeUsuario = 'Usuário';
            }
            
            $dataConclusao = $inscricao['updated_at'] ? $inscricao['updated_at'] : date('Y-m-d H:i:s');
            
            // Gerar PDF usando helper
            require_once __DIR__ . '/../helpers/CertificadoHelper.php';
            
            // Por enquanto, vou retornar HTML simples que pode ser convertido para PDF
            // ou você pode implementar com FPDF/TCPDF
            $html = self::gerarCertificadoHTML($nomeUsuario, $formacao['nome'], $dataConclusao);
            
            // Retornar HTML (pode ser convertido para PDF no frontend ou usando wkhtmltopdf)
            return $response->withHeader('Content-Type', 'text/html; charset=utf-8')
                ->getBody()->write($html);
            
        } catch (Exception $e) {
            error_log('Erro ao fazer download do certificado: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'text/plain')
                ->getBody()->write('Erro ao gerar certificado');
        }
    }
    
    /**
     * Gera HTML do certificado (pode ser convertido para PDF)
     */
    private static function gerarCertificadoHTML($nomeUsuario, $nomeFormacao, $dataConclusao)
    {
        $dataFormatada = date('d/m/Y', strtotime($dataConclusao));
        
        $html = '<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificado de Conclusão</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 0;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
            background: #f0f0f0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .certificado {
            width: 297mm;
            height: 210mm;
            background: #fafafa;
            border: 3px solid #c8c8c8;
            padding: 20mm;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
        }
        .titulo {
            font-size: 28px;
            font-weight: bold;
            color: #323232;
            margin-bottom: 30px;
            letter-spacing: 2px;
        }
        .texto {
            font-size: 16px;
            color: #323232;
            margin: 10px 0;
        }
        .nome {
            font-size: 22px;
            font-weight: bold;
            color: #323232;
            margin: 20px 0;
            text-transform: uppercase;
        }
        .formacao {
            font-size: 18px;
            font-weight: bold;
            color: #323232;
            margin: 20px 0;
        }
        .data {
            font-size: 12px;
            color: #666;
            margin-top: 30px;
        }
    </style>
</head>
<body>
    <div class="certificado">
        <div class="titulo">CERTIFICADO DE CONCLUSÃO</div>
        <div class="texto">Certificamos que</div>
        <div class="nome">' . htmlspecialchars($nomeUsuario) . '</div>
        <div class="texto">concluiu com sucesso a formação</div>
        <div class="formacao">' . htmlspecialchars($nomeFormacao) . '</div>
        <div class="data">Concluído em: ' . $dataFormatada . '</div>
    </div>
</body>
</html>';
        
        return $html;
    }

    /**
     * Calcula a duração total de uma formação somando o tempo_estudo de todas as aulas
     * 
     * @param int $formacaoId ID da formação
     * @return string Duração formatada (ex: "1h 30m" ou "23m")
     */
    private function calcularDuracaoFormacao(int $formacaoId): string
    {
        try {
            $pdo = getDatabase();
            
            // Somar tempo_estudo de todas as aulas da formação
            $sql = "SELECT SUM(fa.tempo_estudo) as total_minutos
                    FROM formacao_aula fa
                    INNER JOIN formacao_modulo fm ON fa.modulo_id = fm.id
                    WHERE fm.formacao_id = :formacao_id
                    AND fa.deleted_at IS NULL
                    AND fm.deleted_at IS NULL";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['formacao_id' => $formacaoId]);
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $totalMinutos = (int)($resultado['total_minutos'] ?? 0);
            
            if ($totalMinutos <= 0) {
                return '0m';
            }
            
            // Calcular horas e minutos
            $horas = floor($totalMinutos / 60);
            $minutos = $totalMinutos % 60;
            
            // Formatar: "Xh Ym" ou "Ym" se for menos de 1 hora
            if ($horas > 0) {
                if ($minutos > 0) {
                    return $horas . 'h ' . $minutos . 'm';
                } else {
                    return $horas . 'h';
                }
            } else {
                return $minutos . 'm';
            }
            
        } catch (Exception $e) {
            error_log('Erro ao calcular duração da formação: ' . $e->getMessage());
            return '0m';
        }
    }
}

