<?php
/**
 * Controller de Categorias de Cursos
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/CategoriaFormacao.php';

class CategoriaFormacaoController extends BaseController
{
    /**
     * Exibe a página de categorias de cursos com listagem e paginação
     */
    public function index($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            return $response->withRedirect('/');
        }
        
        $categoriaModel = new CategoriaFormacao();

        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 10);

        $filtros = [
            'nome' => $queryParams['nome'] ?? '',
            'situacao' => $queryParams['situacao'] ?? ''
        ];

        $filtros = array_filter($filtros, fn($v) => $v !== '');

        $resultado = $categoriaModel->listar($filtros, $pagina, $porPagina);

        return $this->render($response, 'categoria_formacao.twig', [
            'title' => 'Categorias de Cursos - Carris',
            'categorias' => $resultado['dados'],
            'paginacao' => [
                'total' => $resultado['total'],
                'pagina' => $resultado['pagina'],
                'total_paginas' => $resultado['total_paginas'],
                'por_pagina' => $resultado['por_pagina'],
            ],
            'filtros' => $filtros,
        ]);
    }

    /**
     * Cria uma nova categoria (POST JSON)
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

            if (!isset($dados['nome']) || trim($dados['nome']) === '') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Campos obrigatórios não preenchidos: nome'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $categoriaModel = new CategoriaFormacao();

            if ($categoriaModel->nomeExiste($dados['nome'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Já existe uma categoria com este nome'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $id = $categoriaModel->criar([
                'nome' => trim($dados['nome']),
                'tipo' => '',
                'descricao' => $dados['descricao'] ?? null,
                'situacao' => $dados['situacao'] ?? 'ativo',
            ]);

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Categoria criada com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE));

            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao criar categoria de formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar categoria: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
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
            $categoriaModel = new CategoriaFormacao();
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
            error_log('Erro ao buscar categoria de formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar categoria'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma categoria existente (POST)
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

            if (!isset($dados['nome']) || trim($dados['nome']) === '') {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Campos obrigatórios não preenchidos: nome'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $categoriaModel = new CategoriaFormacao();

            // Verificar existência
            if (!$categoriaModel->buscarPorId($id)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Categoria não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            // Verificar nome duplicado
            if ($categoriaModel->nomeExiste($dados['nome'], $id)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Já existe uma categoria com este nome'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $payload = [
                'nome' => trim($dados['nome']),
                'tipo' => '',
            ];

            if (isset($dados['situacao'])) {
                $payload['situacao'] = $dados['situacao'];
            }

            $sucesso = $categoriaModel->atualizar($id, $payload);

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
            error_log('Erro ao atualizar categoria de formação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar categoria: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui uma categoria (POST)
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
            
            error_log("Tentando excluir categoria ID: {$id}");

            if ($id <= 0) {
                error_log("ID inválido: {$id}");
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID inválido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $categoriaModel = new CategoriaFormacao();

            $categoria = $categoriaModel->buscarPorId($id);
            if (!$categoria) {
                error_log("Categoria não encontrada: {$id}");
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Categoria não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            error_log("Categoria encontrada, tentando excluir: {$id}");
            $sucesso = $categoriaModel->excluir($id);

            if (!$sucesso) {
                error_log("Falha ao excluir categoria: {$id}");
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir categoria'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            error_log("Categoria excluída com sucesso: {$id}");
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Categoria excluída com sucesso'
            ], JSON_UNESCAPED_UNICODE));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao excluir categoria de formação: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exporta categorias em formato TXT
     */
    public function exportar($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            return $response->withRedirect('/');
        }
        
        try {
            $categoriaModel = new CategoriaFormacao();
            
            // Buscar todas as categorias (sem paginação)
            $resultado = $categoriaModel->listar([], 1, 10000);
            $categorias = $resultado['dados'];

            // Montar conteúdo do arquivo TXT
            $conteudo = "LISTAGEM DE CATEGORIAS DE FORMAÇÕES\n";
            $conteudo .= str_repeat("=", 60) . "\n";
            $conteudo .= "Data de Exportação: " . date('d/m/Y H:i:s') . "\n";
            $conteudo .= "Total de Categorias: " . count($categorias) . "\n";
            $conteudo .= str_repeat("=", 60) . "\n\n";

            if (empty($categorias)) {
                $conteudo .= "Nenhuma categoria encontrada.\n";
            } else {
                foreach ($categorias as $index => $categoria) {
                    $conteudo .= "CATEGORIA #" . ($index + 1) . "\n";
                    $conteudo .= str_repeat("-", 60) . "\n";
                    $conteudo .= "ID: " . $categoria['id'] . "\n";
                    $conteudo .= "Nome: " . $categoria['nome'] . "\n";
                    $conteudo .= "Tipo: Formação\n";
                    $conteudo .= "Status: " . ucfirst($categoria['situacao']) . "\n";
                    $conteudo .= "Total de Formações: " . ($categoria['total_formacoes'] ?? 0) . "\n";
                    
                    if (!empty($categoria['descricao'])) {
                        $conteudo .= "Descrição: " . $categoria['descricao'] . "\n";
                    }
                    
                    $conteudo .= "Criado em: " . date('d/m/Y H:i:s', strtotime($categoria['criado_em'])) . "\n";
                    $conteudo .= "Atualizado em: " . date('d/m/Y H:i:s', strtotime($categoria['atualizado_em'])) . "\n";
                    $conteudo .= "\n";
                }
            }

            $conteudo .= str_repeat("=", 60) . "\n";
            $conteudo .= "Fim da Listagem\n";

            // Nome do arquivo
            $nomeArquivo = 'categorias_formacoes_' . date('Y-m-d_His') . '.txt';

            // Retornar arquivo para download
            $response->getBody()->write($conteudo);
            return $response
                ->withHeader('Content-Type', 'text/plain; charset=utf-8')
                ->withHeader('Content-Disposition', 'attachment; filename="' . $nomeArquivo . '"')
                ->withHeader('Content-Length', strlen($conteudo));

        } catch (Exception $e) {
            error_log('Erro ao exportar categorias de formação: ' . $e->getMessage());
            $response->getBody()->write('Erro ao exportar categorias: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'text/plain; charset=utf-8');
        }
    }
}

