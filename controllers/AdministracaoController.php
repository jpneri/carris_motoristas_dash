<?php
/**
 * Controller de Utilizadores da Administração
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Funcionario.php';

class AdministracaoController extends BaseController
{
    /**
     * Exibe a página de Utilizadores da administração
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        try {
            // Verificar permissões - Operador não pode acessar Administração
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Redirecionar para aplicação se for operador
                return $response->withHeader('Location', '/aplicacao')->withStatus(302);
            }
            
            $funcionarioModel = new Funcionario();
            
            // Obter parâmetros de filtro e paginação
            $queryParams = $request->getQueryParams();
            $pagina = (int)($queryParams['pagina'] ?? 1);
            $porPagina = (int)($queryParams['por_pagina'] ?? 10);
            
            $filtros = [
                'nome' => $queryParams['nome'] ?? '',
                'status' => $queryParams['status'] ?? '',
                'operador' => $queryParams['operador'] ?? '',
                'permissao' => $queryParams['permissao'] ?? ''
            ];
            
            // Remover filtros vazios
            $filtros = array_filter($filtros, function($value) {
                return $value !== '';
            });
            
            // Filtrar por permissão se for Admin Operador
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Filtrar apenas operadores
                if (empty($filtros['permissao'])) {
                    $filtros['permissao'] = 'operador';
                }
            }
            
            $resultado = $funcionarioModel->listar($filtros, $pagina, $porPagina);
            
            // Filtrar resultados se for Admin Operador
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                if (!empty($operadoresIds)) {
                    $resultado['dados'] = PermissionMiddleware::filtrarOperadoresPorOperador($resultado['dados']);
                    $resultado['total'] = count($resultado['dados']);
                }
            }
            
            $pdo = getDatabase();
            
            // Buscar operadores para filtros
            $sqlOperadores = "SELECT id, nome, codigo FROM operadores WHERE ativo = 1 ORDER BY nome ASC";
            $stmtOperadores = $pdo->query($sqlOperadores);
            $operadores = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
            
            // Buscar permissões para filtros
            // Super Admin vê todas as permissões, outros veem apenas de funcionários
            if (PermissionMiddleware::isSuperAdmin()) {
                $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes ORDER BY tipo_usuario ASC, nome ASC";
            } else {
                $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes WHERE tipo_usuario = 'funcionario' ORDER BY nome ASC";
            }
            $stmtPermissoes = $pdo->query($sqlPermissoes);
            $permissoes = $stmtPermissoes->fetchAll(PDO::FETCH_ASSOC);
            
            return $this->render($response, 'administracao.twig', [
                'title' => 'Utilizadores da Administração - Carris',
                'funcionarios' => $resultado['dados'],
                'operadores' => $operadores,
                'permissoes' => $permissoes,
                'paginacao' => [
                    'total' => $resultado['total'],
                    'pagina' => $resultado['pagina'],
                    'total_paginas' => $resultado['total_paginas'],
                    'por_pagina' => $resultado['por_pagina']
                ],
                'filtros' => $filtros
            ]);
        } catch (Exception $e) {
            error_log('Erro ao buscar funcionários: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            // Retornar estrutura vazia mas válida
            $pdo = getDatabase();
            $operadores = [];
            $permissoes = [];
            
            try {
                $sqlOperadores = "SELECT id, nome, codigo FROM operadores WHERE ativo = 1 ORDER BY nome ASC";
                $stmtOperadores = $pdo->query($sqlOperadores);
                $operadores = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
                
                // Buscar permissões - Super Admin vê todas, outros veem apenas de funcionários
                require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
                if (PermissionMiddleware::isSuperAdmin()) {
                    $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes ORDER BY tipo_usuario ASC, nome ASC";
                } else {
                    $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes WHERE tipo_usuario = 'funcionario' ORDER BY nome ASC";
                }
                $stmtPermissoes = $pdo->query($sqlPermissoes);
                $permissoes = $stmtPermissoes->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e2) {
                error_log('Erro ao buscar operadores/permissoes: ' . $e2->getMessage());
            }
            
            return $this->render($response, 'administracao.twig', [
                'title' => 'Utilizadores da Administração - Carris',
                'funcionarios' => [],
                'operadores' => $operadores,
                'permissoes' => $permissoes,
                'paginacao' => [
                    'total' => 0,
                    'pagina' => 1,
                    'total_paginas' => 0,
                    'por_pagina' => 10
                ],
                'filtros' => [],
                'erro' => 'Erro ao carregar dados: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Retorna um funcionário específico (JSON)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function show($request, $response, $args)
    {
        // Verificar permissões - Operador não pode acessar Administração
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Você não tem permissão para acessar esta funcionalidade'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        $id = (int)$args['id'];
        $funcionarioModel = new Funcionario();
        $funcionario = $funcionarioModel->buscarPorId($id);
        
        if (!$funcionario) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Funcionário não encontrado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        $response->getBody()->write(json_encode([
            'success' => true,
            'data' => $funcionario
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * Cria um novo funcionário (POST)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function store($request, $response, $args)
    {
        // Verificar permissões - Operador não pode acessar Administração
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Você não tem permissão para acessar esta funcionalidade'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        try {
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
            
            // Validação de campos obrigatórios
            $camposObrigatorios = ['nome', 'apelido', 'email', 'senha', 'permissao_id'];
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
                if (!isset($dados[$campo]) || empty(trim($dados[$campo]))) {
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
            
            // Validar email
            if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Email inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar senha
            if (strlen($dados['senha']) < 6) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'A senha deve ter no mínimo 6 caracteres'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar confirmação de senha
            if (!empty($dados['confirmar_senha']) && $dados['senha'] !== $dados['confirmar_senha']) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'As senhas não coincidem'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar permissões de Admin Operador
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Buscar permissão do funcionário que está sendo cadastrado
            $pdo = getDatabase();
            $stmtPermissao = $pdo->prepare("SELECT slug FROM permissoes WHERE id = :id LIMIT 1");
            $stmtPermissao->execute(['id' => (int)$dados['permissao_id']]);
            $permissao = $stmtPermissao->fetch(PDO::FETCH_ASSOC);
            $permissaoSlug = $permissao['slug'] ?? '';
            
            // Se for Admin Operador, só pode cadastrar Operadores
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                if ($permissaoSlug !== 'operador') {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode cadastrar Operadores'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Processar operadores (Tagify retorna como string separada por vírgula ou array)
            $operadores = [];
            if (!empty($dados['operadores'])) {
                if (is_string($dados['operadores'])) {
                    $operadores = array_filter(array_map('intval', explode(',', $dados['operadores'])));
                } elseif (is_array($dados['operadores'])) {
                    $operadores = array_filter(array_map('intval', $dados['operadores']));
                }
            }
            
            // Se for Admin Operador, filtrar apenas operadoras permitidas
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                if (!empty($operadores)) {
                    $operadores = array_intersect($operadores, $operadoresIds);
                    
                    if (empty($operadores)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode associar operadores às suas operadoras'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                } else {
                    // Se não especificou operadoras, usar as do admin
                    if (!empty($operadoresIds)) {
                        $operadores = $operadoresIds;
                    } else {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você precisa ter operadoras associadas para cadastrar operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $funcionarioModel = new Funcionario();
            $id = $funcionarioModel->criar([
                'nome' => trim($dados['nome']),
                'apelido' => trim($dados['apelido']),
                'email' => trim($dados['email']),
                'senha' => $dados['senha'],
                'permissao_id' => (int)$dados['permissao_id'],
                'operadores' => $operadores,
                'status' => $dados['status'] ?? 'ativo',
                'permitir_acesso' => $dados['permitir_acesso'] ?? 'sim'
            ]);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Funcionário criado com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar funcionário: ' . $e->getMessage());
            
            // Verificar se é erro de email duplicado
            if ($e->getCode() === '23000' || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Este email já está cadastrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro no banco de dados ao criar funcionário'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao criar funcionário: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar funcionário: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza um funcionário existente (PUT/POST)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function update($request, $response, $args)
    {
        // Verificar permissões - Operador não pode acessar Administração
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Você não tem permissão para acessar esta funcionalidade'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        try {
            $id = (int)$args['id'];
            
            $dados = [];
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $dados = $request->getParsedBody();
            } else {
                $body = (string)$request->getBody();
                $json = json_decode($body, true);
                if (json_last_error() === JSON_ERROR_NONE) {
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
            
            // Validação de campos obrigatórios (senha é opcional ao editar)
            $camposObrigatorios = ['nome', 'apelido', 'email', 'permissao_id'];
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
                if (!isset($dados[$campo]) || empty(trim($dados[$campo]))) {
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
            
            // Validar email
            if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Email inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar senha se fornecida
            if (!empty($dados['senha'])) {
                if (strlen($dados['senha']) < 6) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'A senha deve ter no mínimo 6 caracteres'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Validar confirmação de senha
                if (!empty($dados['confirmar_senha']) && $dados['senha'] !== $dados['confirmar_senha']) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'As senhas não coincidem'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Verificar permissões de Admin Operador
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            $funcionarioModel = new Funcionario();
            $funcionarioAtual = $funcionarioModel->buscarPorId($id);
            
            if (!$funcionarioAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Funcionário não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Se for Admin Operador, verificar se pode gerenciar este funcionário
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Verificar se é um operador
                if ($funcionarioAtual['permissao_slug'] !== 'operador') {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode editar Operadores'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Verificar se pode gerenciar este operador
                if (!PermissionMiddleware::podeGerenciarOperador($id)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você não tem permissão para editar este operador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Verificar se está tentando alterar a permissão
                if (isset($dados['permissao_id']) && (int)$dados['permissao_id'] !== (int)$funcionarioAtual['permissao_id']) {
                    $pdo = getDatabase();
                    $stmtPermissao = $pdo->prepare("SELECT slug FROM permissoes WHERE id = :id LIMIT 1");
                    $stmtPermissao->execute(['id' => (int)$dados['permissao_id']]);
                    $permissao = $stmtPermissao->fetch(PDO::FETCH_ASSOC);
                    $permissaoSlug = $permissao['slug'] ?? '';
                    
                    if ($permissaoSlug !== 'operador') {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode manter a permissão de Operador'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Processar operadores
            $operadores = [];
            if (!empty($dados['operadores'])) {
                if (is_string($dados['operadores'])) {
                    $operadores = array_filter(array_map('intval', explode(',', $dados['operadores'])));
                } elseif (is_array($dados['operadores'])) {
                    $operadores = array_filter(array_map('intval', $dados['operadores']));
                }
            }
            
            // Se for Admin Operador, filtrar apenas operadoras permitidas
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                if (!empty($operadores)) {
                    $operadores = array_intersect($operadores, $operadoresIds);
                    
                    if (empty($operadores)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode associar operadores às suas operadoras'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $dados['operadores'] = $operadores;
            
            // Verificar se email foi alterado e se já existe
            if ($funcionarioAtual['email'] !== trim($dados['email'])) {
                $pdo = getDatabase();
                $stmt = $pdo->prepare("SELECT id FROM administracao WHERE email = :email AND id != :id AND excluido_em IS NULL");
                $stmt->execute(['email' => trim($dados['email']), 'id' => $id]);
                if ($stmt->fetch()) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Este email já está cadastrado'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            $sucesso = $funcionarioModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar funcionário'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Funcionário atualizado com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar funcionário: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar funcionário: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui um funcionário (DELETE)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function delete($request, $response, $args)
    {
        // Verificar permissões - Operador não pode acessar Administração
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Você não tem permissão para acessar esta funcionalidade'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        try {
            $id = (int)$args['id'];
            $funcionarioModel = new Funcionario();
            
            // Buscar funcionário antes de excluir
            $funcionario = $funcionarioModel->buscarPorId($id);
            if (!$funcionario) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Funcionário não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Fazer DELETE físico no banco
            $sucesso = $funcionarioModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir funcionário'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Funcionário excluído com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir funcionário: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir funcionário: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}

