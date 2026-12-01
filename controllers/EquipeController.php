<?php
/**
 * Controller de Equipes
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/Equipe.php';
require_once __DIR__ . '/../models/Cliente.php';

class EquipeController extends ApiBaseController
{
    /**
     * Lista equipes do usuário autenticado
     * GET /api/equipes
     */
    public function listar($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            // Apenas clientes podem ter equipes
            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Equipes disponíveis apenas para clientes', 403);
            }

            $equipeModel = new Equipe();
            $equipes = $equipeModel->listarEquipesUsuario($usuarioId);

            return $this->respostaSucesso($response, [
                'equipes' => $equipes,
                'total' => count($equipes)
            ]);
        } catch (Exception $e) {
            error_log('Erro ao listar equipes: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar equipes', 500);
        }
    }

    /**
     * Busca detalhes de uma equipe específica
     * GET /api/equipes/{id}
     */
    public function buscar($request, $response, $args)
    {
        try {
            $equipeId = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($equipeId <= 0) {
                return $this->respostaErro($response, 'ID da equipe inválido', 400);
            }

            // Apenas clientes podem ver equipes
            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Equipes disponíveis apenas para clientes', 403);
            }

            $equipeModel = new Equipe();
            $equipe = $equipeModel->buscarPorId($equipeId);

            if ($equipe === false) {
                return $this->respostaErro($response, 'Equipe não encontrada', 404);
            }

            // Verificar se o usuário é membro da equipe
            $isMembro = $equipeModel->isMembro($equipeId, $usuarioId);
            if (!$isMembro) {
                return $this->respostaErro($response, 'Você não é membro desta equipe', 403);
            }

            return $this->respostaSucesso($response, $equipe);
        } catch (Exception $e) {
            error_log('Erro ao buscar equipe: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao buscar equipe', 500);
        }
    }

    /**
     * Entrar em uma equipe
     * POST /api/equipes/{id}/entrar
     */
    public function entrar($request, $response, $args)
    {
        try {
            $equipeId = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($equipeId <= 0) {
                return $this->respostaErro($response, 'ID da equipe inválido', 400);
            }

            // Apenas clientes podem entrar em equipes
            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Equipes disponíveis apenas para clientes', 403);
            }

            $equipeModel = new Equipe();
            
            // Verificar se a equipe existe e está ativa
            $equipe = $equipeModel->buscarPorId($equipeId);
            if ($equipe === false) {
                return $this->respostaErro($response, 'Equipe não encontrada', 404);
            }

            if ($equipe['status'] !== 'ativa') {
                return $this->respostaErro($response, 'Esta equipe não está ativa', 400);
            }

            // Verificar se o usuário já é membro
            if ($equipeModel->isMembro($equipeId, $usuarioId)) {
                return $this->respostaErro($response, 'Você já é membro desta equipe', 400);
            }

            // Verificar se o usuário pertence à mesma operadora da equipe
            $clienteModel = new Cliente();
            $usuario = $clienteModel->buscarPorId($usuarioId);
            
            if (!$usuario) {
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }

            if ((int)$usuario['operador_id'] !== (int)$equipe['operador_id']) {
                return $this->respostaErro($response, 'Você só pode entrar em equipes da sua operadora', 403);
            }

            // Adicionar membro
            $sucesso = $equipeModel->adicionarMembro($equipeId, $usuarioId);

            if ($sucesso) {
                return $this->respostaSucesso($response, [
                    'equipe_id' => $equipeId,
                    'usuario_id' => $usuarioId
                ], 'Você entrou na equipe com sucesso');
            }

            return $this->respostaErro($response, 'Erro ao entrar na equipe', 500);
        } catch (Exception $e) {
            error_log('Erro ao entrar na equipe: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao entrar na equipe', 500);
        }
    }

    /**
     * Sair de uma equipe
     * POST /api/equipes/{id}/sair
     */
    public function sair($request, $response, $args)
    {
        try {
            $equipeId = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($equipeId <= 0) {
                return $this->respostaErro($response, 'ID da equipe inválido', 400);
            }

            // Apenas clientes podem sair de equipes
            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Equipes disponíveis apenas para clientes', 403);
            }

            $equipeModel = new Equipe();

            // Verificar se é membro
            if (!$equipeModel->isMembro($equipeId, $usuarioId)) {
                return $this->respostaErro($response, 'Você não é membro desta equipe', 400);
            }

            // Verificar se é líder (líder não pode sair, precisa transferir liderança primeiro)
            $equipe = $equipeModel->buscarPorId($equipeId);
            if ($equipe && (int)$equipe['lider_id'] === $usuarioId) {
                return $this->respostaErro($response, 'O líder não pode sair da equipe. Transfira a liderança primeiro.', 400);
            }

            // Remover membro
            $sucesso = $equipeModel->removerMembro($equipeId, $usuarioId);

            if ($sucesso) {
                return $this->respostaSucesso($response, [
                    'equipe_id' => $equipeId,
                    'usuario_id' => $usuarioId
                ], 'Você saiu da equipe');
            }

            return $this->respostaErro($response, 'Erro ao sair da equipe', 500);
        } catch (Exception $e) {
            error_log('Erro ao sair da equipe: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao sair da equipe', 500);
        }
    }

    /**
     * Lista equipes disponíveis para o usuário entrar
     * GET /api/equipes/disponiveis
     */
    public function disponiveis($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            // Apenas clientes podem ver equipes
            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Equipes disponíveis apenas para clientes', 403);
            }

            $clienteModel = new Cliente();
            $usuario = $clienteModel->buscarPorId($usuarioId);

            if (!$usuario) {
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }

            $operadorId = (int)$usuario['operador_id'];

            $equipeModel = new Equipe();
            $filtros = [
                'operador_id' => $operadorId,
                'status' => 'ativa'
            ];

            $queryParams = $request->getQueryParams();
            $pagina = (int)($queryParams['pagina'] ?? 1);
            $porPagina = (int)($queryParams['por_pagina'] ?? 20);

            $resultado = $equipeModel->listar($filtros, $pagina, $porPagina);

            // Marcar quais equipes o usuário já é membro
            foreach ($resultado['dados'] as &$equipe) {
                $equipe['eh_membro'] = $equipeModel->isMembro((int)$equipe['id'], $usuarioId);
            }

            return $this->respostaSucesso($response, $resultado);
        } catch (Exception $e) {
            error_log('Erro ao listar equipes disponíveis: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar equipes disponíveis', 500);
        }
    }
}

