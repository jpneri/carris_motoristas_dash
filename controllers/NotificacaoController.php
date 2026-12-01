<?php
/**
 * Controller de Notificações
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/Notificacao.php';

class NotificacaoController extends ApiBaseController
{
    /**
     * Lista notificações do usuário autenticado
     * GET /api/notificacoes
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listar($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        try {
            $model = new Notificacao();

            // Obter parâmetros de query
            $queryParams = $request->getQueryParams();
            $pagina = isset($queryParams['pagina']) ? max(1, (int)$queryParams['pagina']) : 1;
            $porPagina = isset($queryParams['por_pagina']) ? max(1, min(100, (int)$queryParams['por_pagina'])) : 20;

            // Filtros opcionais
            $filtros = array();
            if (isset($queryParams['lida'])) {
                $filtros['lida'] = $queryParams['lida'];
            }
            if (isset($queryParams['tipo'])) {
                $filtros['tipo'] = trim($queryParams['tipo']);
            }

            // Buscar notificações
            $resultado = $model->listar($usuarioId, $filtros, $pagina, $porPagina);

            // Preparar resposta
            $resposta = array(
                'success' => true,
                'message' => 'Notificações obtidas com sucesso',
                'data' => array(
                    'total' => $resultado['total'],
                    'nao_lidas' => $resultado['nao_lidas'],
                    'notificacoes' => $resultado['dados'],
                    'paginacao' => array(
                        'pagina_atual' => $resultado['pagina'],
                        'por_pagina' => $resultado['por_pagina'],
                        'total_paginas' => $resultado['total_paginas']
                    )
                )
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao listar notificações: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar notificações', 500);
        }
    }

    /**
     * Busca uma notificação específica
     * GET /api/notificacoes/{id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function buscar($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $id = isset($args['id']) ? (int)$args['id'] : 0;

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        if ($id <= 0) {
            return $this->respostaErro($response, 'ID da notificação inválido', 400);
        }

        try {
            $model = new Notificacao();
            $notificacao = $model->buscarPorId($id, $usuarioId);

            if ($notificacao === false) {
                return $this->respostaErro($response, 'Notificação não encontrada', 404);
            }

            $resposta = array(
                'success' => true,
                'data' => $notificacao
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao buscar notificação: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao buscar notificação', 500);
        }
    }

    /**
     * Marca uma notificação como lida
     * PUT /api/notificacoes/{id}/ler
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function marcarComoLida($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $id = isset($args['id']) ? (int)$args['id'] : 0;

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        if ($id <= 0) {
            return $this->respostaErro($response, 'ID da notificação inválido', 400);
        }

        try {
            $model = new Notificacao();
            $resultado = $model->marcarComoLida($id, $usuarioId);

            if (!$resultado) {
                return $this->respostaErro($response, 'Notificação não encontrada ou já estava lida', 404);
            }

            // Buscar notificação atualizada
            $notificacao = $model->buscarPorId($id, $usuarioId);

            $resposta = array(
                'success' => true,
                'message' => 'Notificação marcada como lida',
                'data' => array(
                    'id' => $notificacao['id'],
                    'lida' => $notificacao['lida'],
                    'data_leitura' => $notificacao['data_leitura']
                )
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao marcar notificação como lida: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao marcar notificação como lida', 500);
        }
    }

    /**
     * Marca múltiplas notificações como lidas
     * PUT /api/notificacoes/ler-varias
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function marcarMultiplasComoLidas($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $dados = $request->getParsedBody();

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        if (!isset($dados['ids']) || !is_array($dados['ids']) || empty($dados['ids'])) {
            return $this->respostaErro($response, 'Array de IDs é obrigatório', 400);
        }

        try {
            $model = new Notificacao();
            $ids = array_map('intval', $dados['ids']);
            $marcadas = $model->marcarMultiplasComoLidas($ids, $usuarioId);

            if ($marcadas === 0) {
                return $this->respostaErro($response, 'Nenhuma notificação foi marcada como lida', 404);
            }

            $resposta = array(
                'success' => true,
                'message' => $marcadas . ' notificação(ões) marcada(s) como lida(s)',
                'data' => array(
                    'marcadas' => $marcadas,
                    'ids' => $ids,
                    'data_leitura' => date('Y-m-d\TH:i:s\Z')
                )
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao marcar múltiplas notificações como lidas: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao marcar notificações como lidas', 500);
        }
    }

    /**
     * Deleta uma notificação
     * DELETE /api/notificacoes/{id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function deletar($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $id = isset($args['id']) ? (int)$args['id'] : 0;

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        if ($id <= 0) {
            return $this->respostaErro($response, 'ID da notificação inválido', 400);
        }

        try {
            $model = new Notificacao();
            $resultado = $model->deletar($id, $usuarioId);

            if (!$resultado) {
                return $this->respostaErro($response, 'Notificação não encontrada', 404);
            }

            $resposta = array(
                'success' => true,
                'message' => 'Notificação deletada com sucesso',
                'data' => array(
                    'id' => $id
                )
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao deletar notificação: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao deletar notificação', 500);
        }
    }

    /**
     * Deleta múltiplas notificações
     * DELETE /api/notificacoes
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function deletarMultiplas($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $dados = $request->getParsedBody();

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        if (!isset($dados['ids']) || !is_array($dados['ids']) || empty($dados['ids'])) {
            return $this->respostaErro($response, 'Array de IDs é obrigatório', 400);
        }

        try {
            $model = new Notificacao();
            $ids = array_map('intval', $dados['ids']);
            $deletadas = $model->deletarMultiplas($ids, $usuarioId);

            if ($deletadas === 0) {
                return $this->respostaErro($response, 'Nenhuma notificação foi deletada', 404);
            }

            $resposta = array(
                'success' => true,
                'message' => $deletadas . ' notificação(ões) deletada(s)',
                'data' => array(
                    'deletadas' => $deletadas,
                    'ids' => $ids
                )
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao deletar múltiplas notificações: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao deletar notificações', 500);
        }
    }

    /**
     * Retorna contador de notificações não lidas
     * GET /api/notificacoes/contador
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function contador($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');

        // Apenas clientes podem ter notificações
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Notificações disponíveis apenas para clientes', 403);
        }

        try {
            $model = new Notificacao();
            $naoLidas = $model->contarNaoLidas($usuarioId);

            $resposta = array(
                'success' => true,
                'data' => array(
                    'nao_lidas' => $naoLidas
                )
            );

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao contar notificações não lidas: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao contar notificações não lidas', 500);
        }
    }

    /**
     * Envia notificações para todos os colaboradores da operadora do operador
     * POST /dashboard/api/colaboradores/notificar
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function enviarNotificacaoColaboradores($request, $response, $args)
    {
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (!PermissionMiddleware::isOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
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
        
        // Validação
        if (empty($dados['titulo']) || empty($dados['mensagem'])) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Título e mensagem são obrigatórios'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        $pdo = getDatabase();
        $notificacaoModel = new Notificacao();
        
        try {
            // Buscar todos os colaboradores da operadora
            if (PermissionMiddleware::isSuperAdmin()) {
                $sql = "SELECT a.id, a.operador_id
                        FROM aplicacao a
                        INNER JOIN permissoes p ON a.permissao_id = p.id
                        WHERE p.slug = 'colaborador'
                            AND a.excluido_em IS NULL
                            AND a.status = 'ativo'";
                $stmt = $pdo->query($sql);
            } else {
                if (empty($operadoresIds)) {
                    $response->getBody()->write(json_encode([
                        'success' => true,
                        'message' => 'Nenhum colaborador encontrado',
                        'data' => [
                            'enviadas' => 0,
                            'erros' => 0,
                            'total_colaboradores' => 0
                        ]
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                $placeholders = implode(',', array_fill(0, count($operadoresIds), '?'));
                $sql = "SELECT a.id, a.operador_id
                        FROM aplicacao a
                        INNER JOIN permissoes p ON a.permissao_id = p.id
                        WHERE a.operador_id IN ($placeholders)
                            AND p.slug = 'colaborador'
                            AND a.excluido_em IS NULL
                            AND a.status = 'ativo'";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_map('intval', $operadoresIds));
            }
            
            $colaboradores = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $enviadas = 0;
            $erros = 0;
            $idsNotificados = [];
            
            foreach ($colaboradores as $colaborador) {
                $resultado = $notificacaoModel->criar(
                    (int)$colaborador['id'],
                    (int)$colaborador['operador_id'],
                    [
                        'titulo' => $dados['titulo'],
                        'subtitulo' => $dados['subtitulo'] ?? null,
                        'mensagem' => $dados['mensagem'],
                        'tipo' => $dados['tipo'] ?? 'info',
                        'icone' => $dados['icone'] ?? null,
                        'imagem' => $dados['imagem'] ?? null,
                        'prioridade' => $dados['prioridade'] ?? 'media',
                        'data_expiracao' => $dados['data_expiracao'] ?? null
                    ]
                );
                
                if ($resultado) {
                    $enviadas++;
                    $idsNotificados[] = (int)$colaborador['id'];
                } else {
                    $erros++;
                }
            }

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado).
            // Sem canais ativos extras: apenas auditoria do broadcast.
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                if (!empty($idsNotificados)) {
                    NotificacaoHelper::publicarEvento('dashboard.broadcast_colaboradores', [
                        'entidade_tipo' => 'broadcast',
                        'titulo' => $dados['titulo'],
                        'mensagem' => $dados['mensagem'],
                        'override_canais' => [],
                        'dedup_key' => 'broadcast:' . md5(($dados['titulo'] ?? '') . '|' . ($dados['mensagem'] ?? '')) . ':' . date('Y-m-d-H'),
                    ], $idsNotificados);
                }
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper dashboard.broadcast_colaboradores: ' . $e->getMessage());
            }
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'message' => "Notificações enviadas: {$enviadas}. Erros: {$erros}",
                    'data' => [
                        'enviadas' => $enviadas,
                        'erros' => $erros,
                        'total_colaboradores' => count($colaboradores)
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
        } catch (Exception $e) {
            error_log('Erro ao enviar notificações: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao enviar notificações: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}

