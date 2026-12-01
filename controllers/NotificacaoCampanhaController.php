<?php
/**
 * Controller de Campanhas e auditoria do motor de notificacoes (Operador/Super Admin).
 *
 * POST /dashboard/api/notificacoes/campanha
 * GET  /dashboard/api/notificacoes/dispatches
 * GET  /dashboard/api/notificacoes/dispatches/{id}/tentativas
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/NotificacaoDispatch.php';
require_once __DIR__ . '/../models/NotificacaoCanal.php';
require_once __DIR__ . '/../models/NotificacaoTentativa.php';
require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
require_once __DIR__ . '/../config/database.php';

class NotificacaoCampanhaController extends ApiBaseController
{
    private function autorizarOperador($response)
    {
        if (!PermissionMiddleware::isOperador() && !PermissionMiddleware::isSuperAdmin()) {
            return $this->respostaErro($response, 'Acesso negado', 403);
        }
        return null;
    }

    /**
     * POST /dashboard/api/notificacoes/campanha
     *
     * Body JSON:
     *   {
     *     "titulo": "string",
     *     "mensagem": "string",
     *     "canais": ["in_app", "push", "email"],   // opcional
     *     "operador_id": 1,                         // opcional (Super Admin)
     *     "filtro": { "permissao": "colaborador" } // opcional
     *   }
     */
    public function criar($request, $response, $args)
    {
        $bloqueio = $this->autorizarOperador($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        $dados = $request->getParsedBody();
        $erros = $this->validarCamposObrigatorios($dados, ['titulo', 'mensagem']);
        if (!empty($erros)) {
            return $this->respostaErro($response, 'Campos obrigatorios ausentes', 422, $erros);
        }

        try {
            $pdo = getDatabase();
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $isSuper = PermissionMiddleware::isSuperAdmin();

            $where = ['a.excluido_em IS NULL', "a.status = 'ativo'"];
            $params = [];

            if (!$isSuper) {
                if (empty($operadoresIds)) {
                    return $this->respostaSucesso($response, ['evento_id' => null, 'destinatarios' => 0], 'Sem operadores no escopo');
                }
                $placeholders = implode(',', array_fill(0, count($operadoresIds), '?'));
                $where[] = "a.operador_id IN ($placeholders)";
                $params = array_merge($params, array_map('intval', $operadoresIds));
            } elseif (!empty($dados['operador_id'])) {
                $where[] = 'a.operador_id = ?';
                $params[] = (int)$dados['operador_id'];
            }

            // Filtro opcional por permissao
            $permissaoSlug = $dados['filtro']['permissao'] ?? null;
            if (!empty($permissaoSlug)) {
                $sql = "SELECT a.id FROM aplicacao a
                        INNER JOIN permissoes p ON a.permissao_id = p.id
                        WHERE " . implode(' AND ', $where) . " AND p.slug = ?";
                $params[] = (string)$permissaoSlug;
            } else {
                $sql = "SELECT a.id FROM aplicacao a WHERE " . implode(' AND ', $where);
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $ids = array_map(fn($r) => (int)$r['id'], $stmt->fetchAll(PDO::FETCH_ASSOC));

            if (empty($ids)) {
                return $this->respostaSucesso($response, ['evento_id' => null, 'destinatarios' => 0], 'Sem destinatarios');
            }

            $payload = [
                'entidade_tipo' => 'campanha',
                'titulo' => $dados['titulo'],
                'mensagem' => $dados['mensagem'],
                'dedup_key' => 'campanha:' . md5(json_encode($dados, JSON_UNESCAPED_UNICODE)) . ':' . date('Y-m-d-H'),
            ];
            $opts = [];
            if (!empty($dados['canais']) && is_array($dados['canais'])) {
                $opts['override_canais'] = $dados['canais'];
            }

            $eventoId = NotificacaoHelper::publicarEvento('dashboard.campanha', $payload, $ids, $opts);

            return $this->respostaSucesso($response, [
                'evento_id' => $eventoId,
                'destinatarios' => count($ids),
            ], 'Campanha enfileirada', 201);
        } catch (Exception $e) {
            error_log('Erro ao criar campanha: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao criar campanha', 500);
        }
    }

    /**
     * GET /dashboard/api/notificacoes/dispatches
     */
    public function listarDispatches($request, $response, $args)
    {
        $bloqueio = $this->autorizarOperador($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        try {
            $params = $request->getQueryParams();
            $filtros = [
                'evento' => $params['evento'] ?? null,
                'status' => $params['status'] ?? null,
                'destinatario_usuario_id' => $params['destinatario_usuario_id'] ?? null,
                'evento_id' => $params['evento_id'] ?? null,
            ];
            $filtros = array_filter($filtros, fn($v) => $v !== null && $v !== '');

            // Operador nao-super so ve dispatches dos seus operadores
            if (!PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                if (!empty($operadoresIds)) {
                    $filtros['operador_id'] = (int)$operadoresIds[0]; // simplificado: 1 op
                }
            }

            $pagina = max(1, (int)($params['pagina'] ?? 1));
            $porPagina = min(100, max(1, (int)($params['por_pagina'] ?? 20)));

            $model = new NotificacaoDispatch();
            $resultado = $model->listar($filtros, $pagina, $porPagina);
            return $this->respostaSucesso($response, $resultado, 'Dispatches obtidos');
        } catch (Exception $e) {
            error_log('Erro ao listar dispatches: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar dispatches', 500);
        }
    }

    /**
     * GET /dashboard/api/notificacoes/dispatches/{id}/tentativas
     */
    public function tentativasPorDispatch($request, $response, $args)
    {
        $bloqueio = $this->autorizarOperador($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        $id = (int)($args['id'] ?? 0);
        if ($id <= 0) {
            return $this->respostaErro($response, 'ID invalido', 400);
        }

        try {
            $dispatchModel = new NotificacaoDispatch();
            $dispatch = $dispatchModel->buscarPorId($id);
            if (!$dispatch) {
                return $this->respostaErro($response, 'Dispatch nao encontrado', 404);
            }

            $canalModel = new NotificacaoCanal();
            $tentativaModel = new NotificacaoTentativa();
            $canais = $canalModel->listarPorDispatch($id);
            $tentativas = $tentativaModel->listarPorDispatch($id);

            return $this->respostaSucesso($response, [
                'dispatch' => $dispatch,
                'canais' => $canais,
                'tentativas' => $tentativas,
            ], 'Auditoria obtida');
        } catch (Exception $e) {
            error_log('Erro ao buscar auditoria: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao buscar auditoria', 500);
        }
    }
}
