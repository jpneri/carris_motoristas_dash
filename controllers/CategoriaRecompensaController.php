<?php
/**
 * Controller de Categorias de Recompensas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/CategoriaRecompensa.php';

class CategoriaRecompensaController extends BaseController
{
    /**
     * Exibe a página de categorias de recompensas
     */
    public function index($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            return $response->withRedirect('/');
        }
        
        $categoriaModel = new CategoriaRecompensa();
        
        // Obter parâmetros de filtro e paginação
        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 10);
        
        $filtros = [
            'nome' => $queryParams['nome'] ?? '',
            'tipo' => $queryParams['tipo'] ?? '',
            'situacao' => $queryParams['situacao'] ?? ''
        ];
        
        // Remover filtros vazios
        $filtros = array_filter($filtros, function($value) {
            return $value !== '';
        });
        
        $resultado = $categoriaModel->listar($filtros, $pagina, $porPagina);
        $estatisticas = $categoriaModel->obterEstatisticas();
        
        return $this->render($response, 'categoria_recompensa.twig', [
            'title' => 'Categorias de Recompensas - Carris',
            'categorias' => $resultado['dados'],
            'paginacao' => [
                'total' => $resultado['total'],
                'pagina' => $resultado['pagina'],
                'total_paginas' => $resultado['total_paginas'],
                'por_pagina' => $resultado['por_pagina']
            ],
            'filtros' => $filtros,
            'estatisticas' => $estatisticas
        ]);
    }

    /**
     * Busca uma categoria por ID (GET/JSON)
     */
    public function show($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $id = (int)$args['id'];
            $categoriaModel = new CategoriaRecompensa();
            $categoria = $categoriaModel->buscarPorId($id);
            
            if (!$categoria) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Categoria não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $categoria
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar categoria: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar categoria'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Cria uma nova categoria (POST)
     */
    public function store($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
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
            }
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validação de campos obrigatórios
            if (!isset($dados['nome']) || trim($dados['nome']) === '') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'O campo Nome é obrigatório'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $categoriaModel = new CategoriaRecompensa();
            
            // Verificar se o nome já existe
            if ($categoriaModel->nomeExiste($dados['nome'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Já existe uma categoria com este nome'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $id = $categoriaModel->criar([
                'nome' => trim($dados['nome']),
                'tipo' => trim($dados['tipo'] ?? ''),
                'descricao' => trim($dados['descricao'] ?? ''),
                'situacao' => $dados['situacao'] ?? 'ativo'
            ]);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Categoria criada com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao criar categoria: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar categoria: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma categoria existente (POST/PUT)
     */
    public function update($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $id = (int)$args['id'];
            
            $dados = [];
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            }
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $categoriaModel = new CategoriaRecompensa();
            
            // Verificar se a categoria existe
            $categoriaAtual = $categoriaModel->buscarPorId($id);
            if (!$categoriaAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Categoria não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se o nome já existe (exceto o próprio)
            if (isset($dados['nome']) && $categoriaModel->nomeExiste($dados['nome'], $id)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Já existe uma categoria com este nome'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Atualizar categoria
            $sucesso = $categoriaModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar categoria'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Categoria atualizada com sucesso'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar categoria: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar categoria: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui uma categoria (DELETE/POST)
     */
    public function delete($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $id = (int)$args['id'];
            
            if ($id <= 0) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID inválido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $categoriaModel = new CategoriaRecompensa();
            
            // Buscar categoria antes de excluir
            $categoria = $categoriaModel->buscarPorId($id);
            if (!$categoria) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Categoria não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Fazer soft delete (o método excluir já valida se tem recompensas vinculadas)
            $sucesso = $categoriaModel->excluir($id);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir categoria'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Categoria excluída com sucesso'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir categoria: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista categorias ativas (para usar em selects)
     */
    public function listarAtivas($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $categoriaModel = new CategoriaRecompensa();
            $categorias = $categoriaModel->listarAtivas();
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $categorias
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar categorias ativas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar categorias'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}
