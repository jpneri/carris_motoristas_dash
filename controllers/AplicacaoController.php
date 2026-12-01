<?php
/**
 * Controller de Utilizadores da Aplicação
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Cliente.php';

class AplicacaoController extends BaseController
{
    /**
     * Exibe a página de Utilizadores da aplicação
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        try {
            $clienteModel = new Cliente();
            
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
            
            // Filtrar por permissão baseado no tipo de usuário
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Se for Admin Operador
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                if (!empty($operadoresIds)) {
                    // Passar os IDs diretamente para filtrar por operador_id OU campo JSON operadores
                    if (empty($filtros['operadores_ids'])) {
                        $filtros['operadores_ids'] = $operadoresIds;
                    }
                    // Filtrar por hierarquia: mostrar operadores, colaboradores e utilizadores
                    // Admin-operador pode gerenciar operadores, colaboradores e utilizadores
                    // Se não houver filtro de permissão específico, aplicar filtro de hierarquia
                    if (empty($filtros['permissao'])) {
                        // Usar filtro de múltiplas permissões (será processado no model)
                        $filtros['permissoes'] = ['operador', 'colaborador', 'utilizador'];
                    }
                } else {
                    // Se não tem operadoras, não pode ver ninguém
                    $filtros = ['nome' => 'NENHUM_RESULTADO'];
                }
            }
            // Se for Operador
            elseif (PermissionMiddleware::isOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                if (!empty($operadoresIds)) {
                    // Adicionar filtro de operador
                    if (empty($filtros['operador'])) {
                        $filtros['operador'] = implode(',', $operadoresIds);
                    }
                    // Adicionar filtro de permissão para mostrar apenas colaboradores
                    if (empty($filtros['permissao'])) {
                        $filtros['permissao'] = 'colaborador';
                    }
                } else {
                    // Se não tem operadoras, não pode ver ninguém
                    $filtros = ['nome' => 'NENHUM_RESULTADO'];
                }
            }
            
            // Remover filtros vazios
            $filtros = array_filter($filtros, function($value) {
                return $value !== '';
            });
            
            $resultado = $clienteModel->listar($filtros, $pagina, $porPagina);
            
            $pdo = getDatabase();
            
            // Buscar permissões para filtros
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isSuperAdmin()) {
                // Super Admin vê todas as permissões
                $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes ORDER BY tipo_usuario ASC, nome ASC";
            } elseif (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Admin Operador vê apenas Operador, Colaborador e Utilizador (para cadastro)
                $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes WHERE slug IN ('operador', 'colaborador', 'utilizador') ORDER BY nome ASC";
            } else {
                // Outros veem apenas permissões de clientes
                $sqlPermissoes = "SELECT id, nome, slug, tipo_usuario FROM permissoes WHERE tipo_usuario = 'cliente' ORDER BY nome ASC";
            }
            $stmtPermissoes = $pdo->query($sqlPermissoes);
            $permissoes = $stmtPermissoes->fetchAll(PDO::FETCH_ASSOC);
            
            // Buscar operadores configurados
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Para admin-operador, filtrar apenas os operadores dele
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                if (!empty($operadoresIds)) {
                    $sqlOperadores = "SELECT id, nome, codigo FROM operadores WHERE ativo = 1 AND id IN (" . implode(',', array_map('intval', $operadoresIds)) . ") ORDER BY nome ASC";
                    $stmtOperadores = $pdo->query($sqlOperadores);
                    $operadoresConfigurados = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    $operadoresConfigurados = [];
                }
            } else {
                // Para super admin e outros, buscar todos os operadores ativos
                $sqlOperadores = "SELECT id, nome, codigo FROM operadores WHERE ativo = 1 ORDER BY nome ASC";
                $stmtOperadores = $pdo->query($sqlOperadores);
                $operadoresConfigurados = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
            }
            
            return $this->render($response, 'aplicacao.twig', [
                'title' => 'Utilizadores da Aplicação - Carris',
                'clientes' => $resultado['dados'],
                'permissoes' => $permissoes,
                'paginacao' => [
                    'total' => $resultado['total'],
                    'pagina' => $resultado['pagina'],
                    'total_paginas' => $resultado['total_paginas'],
                    'por_pagina' => $resultado['por_pagina']
                ],
                'filtros' => $filtros,
                'operadores_configurados' => $operadoresConfigurados
            ]);
            
        } catch (PDOException $e) {
            error_log('Erro PDO ao buscar clientes: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            return $this->render($response, 'aplicacao.twig', [
                'title' => 'Utilizadores da Aplicação - Carris',
                'clientes' => [],
                'permissoes' => [],
                'paginacao' => [
                    'total' => 0,
                    'pagina' => 1,
                    'total_paginas' => 0,
                    'por_pagina' => 10
                ],
                'filtros' => [],
                'erro' => 'Erro ao carregar dados. Tente novamente mais tarde.'
            ]);
        } catch (Exception $e) {
            error_log('Erro geral ao buscar clientes: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            return $this->render($response, 'aplicacao.twig', [
                'title' => 'Utilizadores da Aplicação - Carris',
                'clientes' => [],
                'permissoes' => [],
                'paginacao' => [
                    'total' => 0,
                    'pagina' => 1,
                    'total_paginas' => 0,
                    'por_pagina' => 10
                ],
                'filtros' => [],
                'erro' => 'Erro ao carregar dados. Tente novamente mais tarde.'
            ]);
        }
    }

    /**
     * Retorna um cliente específico (JSON)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function show($request, $response, $args)
    {
        $id = (int)$args['id'];
        $clienteModel = new Cliente();
        $cliente = $clienteModel->buscarPorId($id);
        
        if (!$cliente) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Cliente não encontrado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        // Validação: OPERADOR só pode ver colaboradores dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            // Verificar se pode gerenciar este colaborador
            if (!PermissionMiddleware::podeGerenciarColaborador($id)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado. Você não tem permissão para ver este colaborador.'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se é colaborador (operador só pode ver colaboradores)
            $permissaoSlug = $cliente['permissao_slug'] ?? '';
            if ($permissaoSlug !== 'colaborador') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado. Você só pode ver colaboradores.'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        }
        
        $response->getBody()->write(json_encode([
            'success' => true,
            'data' => $cliente
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * Cria um novo cliente (POST)
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function store($request, $response, $args)
    {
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
            
            // Processar operadores ANTES da validação (pode ser string separada por vírgula ou array)
            $operadores = [];
            
            // Verificar se é admin-operador para processar campo hidden
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            $isAdminOperador = PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin();
            
            // Processar operadores: verificar múltiplas fontes possíveis
            // 1. Campo 'operadores' (array do select múltiplo)
            if (!empty($dados['operadores'])) {
                if (is_array($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                } elseif (is_string($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operadores'])), 'is_numeric'));
                }
            }
            
            // 2. Campo 'operador' (string separada por vírgula do JavaScript)
            if (empty($operadores) && !empty($dados['operador'])) {
                if (is_string($dados['operador'])) {
                    $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operador'])), 'is_numeric'));
                } elseif (is_array($dados['operador'])) {
                    $operadores = array_map('intval', array_filter($dados['operador'], 'is_numeric'));
                }
            }
            
            // 3. Fallback para operador_id se operador não foi enviado
            if (empty($operadores) && !empty($dados['operador_id'])) {
                $operadores = [(int)$dados['operador_id']];
            }
            
            // 4. Se for admin-operador e não tiver operadores, usar os operadores do admin-operador
            if ($isAdminOperador && empty($operadores)) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                if (!empty($operadoresIds)) {
                    $operadores = array_map('intval', $operadoresIds);
                }
            }
            
            // Pegar o primeiro operador para operador_id (compatibilidade)
            if (!empty($operadores)) {
                $dados['operador_id'] = $operadores[0];
            }
            
            // Validação de campos obrigatórios
            $camposObrigatorios = ['nome', 'apelido', 'email', 'senha', 'operador_id', 'permissao_id'];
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
            
            // Verificar permissões para cadastro
            // $isAdminOperador já foi definido acima
            $operadorId = !empty($operadores) ? $operadores[0] : (int)($dados['operador_id'] ?? 0);
            
            // Buscar permissão do usuário que está sendo cadastrado
            $pdo = getDatabase();
            $stmtPermissao = $pdo->prepare("SELECT slug FROM permissoes WHERE id = :id LIMIT 1");
            $stmtPermissao->execute(['id' => (int)$dados['permissao_id']]);
            $permissao = $stmtPermissao->fetch(PDO::FETCH_ASSOC);
            $permissaoSlug = $permissao['slug'] ?? '';
            
            // Verificar se é Admin Operador
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Admin Operador na página "Aplicação" só pode cadastrar Utilizadores
                if ($permissaoSlug !== 'utilizador') {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode cadastrar Utilizadores'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Verificar se pode cadastrar na operadora especificada
                    if (!PermissionMiddleware::podeCadastrarColaborador($operadorId)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                        'message' => 'Você só pode cadastrar utilizadores na sua operadora'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Verificar se é Operador tentando cadastrar colaborador
            if (PermissionMiddleware::isOperador() && !PermissionMiddleware::isAdminOperador()) {
                // Verificar se pode cadastrar na operadora especificada
                if (!PermissionMiddleware::podeCadastrarColaborador($operadorId)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode cadastrar colaboradores na sua operadora'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Forçar permissão de Colaborador para usuários cadastrados por Operador
                $stmtPermissao = $pdo->prepare("SELECT id FROM permissoes WHERE slug = 'colaborador' AND tipo_usuario = 'cliente' LIMIT 1");
                $stmtPermissao->execute();
                $permissaoColaborador = $stmtPermissao->fetch(PDO::FETCH_ASSOC);
                
                if ($permissaoColaborador) {
                    $dados['permissao_id'] = (int)$permissaoColaborador['id'];
                }
            }
            
            $clienteModel = new Cliente();
            $dadosCriar = [
                'nome' => trim($dados['nome']),
                'apelido' => trim($dados['apelido']),
                'email' => trim($dados['email']),
                'senha' => $dados['senha'],
                'operador_id' => $operadorId,
                'permissao_id' => (int)$dados['permissao_id'],
                'status' => $dados['status'] ?? 'ativo'
            ];
            // Adicionar operadores se houver múltiplos (para futuro suporte a campo JSON)
            if (!empty($operadores)) {
                $dadosCriar['operadores'] = $operadores;
            }
            $id = $clienteModel->criar($dadosCriar);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Cliente criado com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar cliente: ' . $e->getMessage());
            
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
                'message' => 'Erro no banco de dados ao criar cliente'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao criar cliente: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar cliente: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza um cliente existente (PUT/POST)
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
            
            // Se apenas status for enviado, permitir atualização apenas do status
            $isUpdateStatusOnly = isset($dados['status']) && count($dados) === 1;
            
            if (!$isUpdateStatusOnly) {
                // Validação de campos obrigatórios (senha é opcional ao editar)
                $camposObrigatorios = ['nome', 'apelido', 'email', 'operador_id', 'permissao_id'];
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
            }
            
            $clienteModel = new Cliente();
            $clienteAtual = $clienteModel->buscarPorId($id);
            
            if (!$clienteAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Cliente não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Processar operadores (pode ser string separada por vírgula ou array)
            if (!$isUpdateStatusOnly) {
                $operadores = [];
                
                // Verificar se é admin-operador
                require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
                $isAdminOperador = PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin();
                
                // Processar operadores: verificar múltiplas fontes possíveis
                // 1. Campo 'operadores' (array do select múltiplo)
                if (!empty($dados['operadores'])) {
                    if (is_array($dados['operadores'])) {
                        $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                    } elseif (is_string($dados['operadores'])) {
                        $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operadores'])), 'is_numeric'));
                    }
                }
                
                // 2. Campo 'operador' (string separada por vírgula do JavaScript)
                if (empty($operadores) && !empty($dados['operador'])) {
                    if (is_string($dados['operador'])) {
                        $operadores = array_map('intval', array_filter(array_map('trim', explode(',', $dados['operador'])), 'is_numeric'));
                    } elseif (is_array($dados['operador'])) {
                        $operadores = array_map('intval', array_filter($dados['operador'], 'is_numeric'));
                    }
                }
                
                // 3. Fallback para operador_id se operador não foi enviado
                if (empty($operadores) && !empty($dados['operador_id'])) {
                    $operadores = [(int)$dados['operador_id']];
                }
                
                // 4. Se for admin-operador e não tiver operadores, usar os operadores do admin-operador
                if ($isAdminOperador && empty($operadores)) {
                    $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                    if (!empty($operadoresIds)) {
                        $operadores = array_map('intval', $operadoresIds);
                    }
                }
                
                // Pegar o primeiro operador para operador_id (compatibilidade)
                $operadorId = !empty($operadores) ? $operadores[0] : (int)($dados['operador_id'] ?? 0);
                $dados['operador_id'] = $operadorId;
                $dados['operadores'] = $operadores;
            }
            
            // Verificar permissões
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Se for Admin Operador
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Verificar se pode gerenciar este usuário (utilizador)
                $permissaoSlug = $clienteAtual['permissao_slug'] ?? '';
                if ($permissaoSlug !== 'utilizador') {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode editar Utilizadores'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Validar que a permissão sendo enviada também é "utilizador"
                if (!$isUpdateStatusOnly && isset($dados['permissao_id'])) {
                    $pdo = getDatabase();
                    $stmtPermissao = $pdo->prepare("SELECT slug FROM permissoes WHERE id = :id LIMIT 1");
                    $stmtPermissao->execute(['id' => (int)$dados['permissao_id']]);
                    $permissao = $stmtPermissao->fetch(PDO::FETCH_ASSOC);
                    $novaPermissaoSlug = $permissao['slug'] ?? '';
                    
                    if ($novaPermissaoSlug !== 'utilizador') {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode editar Utilizadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
                
                // Verificar se pode gerenciar este utilizador (verificar operadores)
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                $clienteOperadorId = (int)($clienteAtual['operador_id'] ?? 0);
                
                // Verificar também no campo JSON operadores
                $clienteOperadores = $clienteAtual['operadores_ids'] ?? [];
                $pertenceOperador = false;
                
                if ($clienteOperadorId && in_array($clienteOperadorId, $operadoresIds)) {
                    $pertenceOperador = true;
                } elseif (!empty($clienteOperadores) && is_array($clienteOperadores)) {
                    foreach ($clienteOperadores as $operadorId) {
                        if (in_array((int)$operadorId, $operadoresIds)) {
                            $pertenceOperador = true;
                            break;
                        }
                    }
                }
                
                if (!$pertenceOperador) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você não tem permissão para editar este utilizador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Verificar se está tentando alterar para uma operadora não permitida
                if (!$isUpdateStatusOnly && isset($dados['operador_id'])) {
                    $novoOperadorId = (int)$dados['operador_id'];
                    if (!PermissionMiddleware::podeCadastrarColaborador($novoOperadorId)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você não tem permissão para alterar para esta operadora'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            // Se for Operador
            elseif (PermissionMiddleware::isOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Verificar se pode gerenciar este colaborador
                if (!PermissionMiddleware::podeGerenciarColaborador($id)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você não tem permissão para editar este colaborador'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Verificar se é colaborador
                if ($clienteAtual['permissao_slug'] !== 'colaborador') {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você só pode editar colaboradores'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Operador não pode alterar a operadora do colaborador
                if (isset($dados['operador_id'])) {
                    $operadorIdAtual = (int)($clienteAtual['operador_id'] ?? 0);
                    $novoOperadorId = (int)$dados['operador_id'];
                    
                    if ($operadorIdAtual !== $novoOperadorId) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você não tem permissão para alterar a operadora do colaborador'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            // Se for apenas atualização de status, fazer update direto
            if ($isUpdateStatusOnly) {
                $novoStatus = $dados['status'];
                if (!in_array($novoStatus, ['ativo', 'inativo'])) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Status inválido. Valores permitidos: ativo, inativo'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                $pdo = getDatabase();
                $sql = "UPDATE aplicacao SET status = :status WHERE id = :id AND excluido_em IS NULL";
                $stmt = $pdo->prepare($sql);
                $sucesso = $stmt->execute(['status' => $novoStatus, 'id' => $id]);
                
                if (!$sucesso) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao atualizar status do cliente'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Status do cliente atualizado com sucesso'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se email foi alterado e se já existe
            if ($clienteAtual['email'] !== trim($dados['email'])) {
                $pdo = getDatabase();
                $stmt = $pdo->prepare("SELECT id FROM aplicacao WHERE email = :email AND id != :id AND excluido_em IS NULL");
                $stmt->execute(['email' => trim($dados['email']), 'id' => $id]);
                if ($stmt->fetch()) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Este email já está cadastrado'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            $sucesso = $clienteModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar cliente'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Cliente atualizado com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar cliente: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar cliente: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui um cliente (DELETE)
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
            $clienteModel = new Cliente();
            
            // Buscar cliente antes de excluir
            $cliente = $clienteModel->buscarPorId($id);
            if (!$cliente) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Cliente não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Fazer DELETE físico no banco
            $sucesso = $clienteModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir cliente'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Cliente excluído com sucesso'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir cliente: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir cliente: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Monitora pontos acumulados pelos Colaboradores
     * GET /dashboard/api/colaboradores/pontos
     */
    public function monitorarPontos($request, $response, $args)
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
        $pdo = getDatabase();
        
        // Se for super admin, buscar todos os colaboradores
        if (PermissionMiddleware::isSuperAdmin()) {
            $sql = "SELECT 
                        a.id,
                        CONCAT(a.nome, ' ', a.apelido) AS nome_completo,
                        a.email,
                        a.pontuacao,
                        a.diamante,
                        a.estrela,
                        a.nivel,
                        o.nome AS operador_nome
                    FROM aplicacao a
                    INNER JOIN permissoes p ON a.permissao_id = p.id
                    INNER JOIN operadores o ON a.operador_id = o.id
                    WHERE p.slug = 'colaborador'
                        AND a.excluido_em IS NULL
                    ORDER BY a.pontuacao DESC, a.nome ASC";
            $stmt = $pdo->query($sql);
        } else {
            // Se for operador, buscar apenas da sua operadora
            if (empty($operadoresIds)) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'data' => [
                        'colaboradores' => [],
                        'totais' => [
                            'total_pontuacao' => 0,
                            'total_diamante' => 0,
                            'total_estrela' => 0,
                            'total_colaboradores' => 0
                        ]
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $placeholders = implode(',', array_fill(0, count($operadoresIds), '?'));
            $sql = "SELECT 
                        a.id,
                        CONCAT(a.nome, ' ', a.apelido) AS nome_completo,
                        a.email,
                        a.pontuacao,
                        a.diamante,
                        a.estrela,
                        a.nivel,
                        o.nome AS operador_nome
                    FROM aplicacao a
                    INNER JOIN permissoes p ON a.permissao_id = p.id
                    INNER JOIN operadores o ON a.operador_id = o.id
                    WHERE a.operador_id IN ($placeholders)
                        AND p.slug = 'colaborador'
                        AND a.excluido_em IS NULL
                    ORDER BY a.pontuacao DESC, a.nome ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_map('intval', $operadoresIds));
        }
        
        $colaboradores = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calcular totais
        $totais = [
            'total_pontuacao' => array_sum(array_column($colaboradores, 'pontuacao')),
            'total_diamante' => array_sum(array_column($colaboradores, 'diamante')),
            'total_estrela' => array_sum(array_column($colaboradores, 'estrela')),
            'total_colaboradores' => count($colaboradores)
        ];
        
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->getBody()->write(json_encode([
                'success' => true,
                'data' => [
                    'colaboradores' => $colaboradores,
                    'totais' => $totais
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

