<?php
/**
 * Controller para Desafios em Grupo
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/DesafioGrupo.php';
require_once __DIR__ . '/../models/Desafio.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Notificacao.php';

class DesafioGrupoController extends ApiBaseController
{
    /**
     * Cria um convite para desafio em grupo
     * POST /api/desafio/grupo/convite
     */
    public function criarConvite($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem criar convites', 403);
            }

            $dados = $request->getParsedBody();
            
            // Validar campos obrigatórios
            $erros = $this->validarCamposObrigatorios($dados, ['desafio_id', 'convidados']);
            if (!empty($erros)) {
                return $this->respostaErro($response, 'Dados inválidos', 400, $erros);
            }

            $desafioId = (int)$dados['desafio_id'];
            $convidados = is_array($dados['convidados']) ? $dados['convidados'] : [];
            $convidados = array_values(array_unique(array_map('intval', $convidados)));
            $convidados = array_values(array_filter($convidados, function ($id) use ($usuarioId) {
                return $id > 0 && $id !== (int)$usuarioId;
            }));

            if (empty($convidados)) {
                return $this->respostaErro($response, 'Informe pelo menos um convidado válido (diferente do líder).', 400);
            }

            // Buscar dados do desafio
            $desafioModel = new Desafio();
            $desafio = $desafioModel->buscarPorId($desafioId);

            if (!$desafio) {
                return $this->respostaErro($response, 'Desafio não encontrado', 404);
            }

            // Verificar se é desafio em grupo
            if (empty($desafio['tipo_quantidade_pessoas']) || $desafio['tipo_quantidade_pessoas'] === 'Individual') {
                return $this->respostaErro($response, 'Este desafio não é em grupo', 400);
            }

            // Buscar dados do usuário (lider)
            $clienteModel = new Cliente();
            $lider = $clienteModel->buscarPorId($usuarioId);

            if (!$lider || !isset($lider['operador_id'])) {
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }

            $operadorId = (int)$lider['operador_id'];
            
            if ($operadorId <= 0) {
                return $this->respostaErro($response, 'Operador inválido', 400);
            }

            // Verificar se o usuário já participa de algum grupo do desafio
            $desafioGrupoModel = new DesafioGrupo();
            $conviteExistente = $desafioGrupoModel->buscarGrupoAtivoUsuarioDesafio($desafioId, $usuarioId);
            
            if ($conviteExistente) {
                return $this->respostaErro($response, 'Você já participa de um grupo deste desafio', 400);
            }

            // Criar convite
            try {
                $conviteId = $desafioGrupoModel->criarConvite($desafioId, $usuarioId, $operadorId, $convidados);
            } catch (Exception $e) {
                error_log("Exceção ao criar convite: " . $e->getMessage());
                error_log("Stack trace: " . $e->getTraceAsString());
                return $this->respostaErro($response, 'Erro ao criar convite: ' . $e->getMessage(), 500);
            }

            if (!$conviteId) {
                error_log("Falha ao criar convite. Desafio: {$desafioId}, Líder: {$usuarioId}, Operador: {$operadorId}");
                $erro = $desafioGrupoModel->getUltimoErro();
                if ($erro && isset($erro['message'])) {
                    return $this->respostaErro($response, $erro['message'], $erro['status'] ?? 500);
                }
                return $this->respostaErro($response, 'Erro ao criar convite. Tente novamente.', 500);
            }

            // Enviar notificações para os convidados
            $notificacaoModel = new Notificacao();
            $liderNome = trim(($lider['nome'] ?? '') . ' ' . ($lider['apelido'] ?? ''));
            $idsConvidadosNotificados = [];
            
            foreach ($convidados as $convidadoId) {
                $convidadoId = (int)$convidadoId;
                if ($convidadoId != $usuarioId && $convidadoId > 0) {
                    $clienteConvidado = $clienteModel->buscarPorId($convidadoId);
                    if ($clienteConvidado && isset($clienteConvidado['operador_id'])) {
                        $notificacaoModel->criar(
                            $convidadoId,
                            (int)$clienteConvidado['operador_id'],
                            [
                                'titulo' => 'Convite para Desafio em Grupo',
                                'subtitulo' => $desafio['nome'],
                                'mensagem' => $liderNome . ' convidou você para participar do desafio "' . $desafio['nome'] . '"',
                                'tipo' => 'desafio_grupo',
                                'icone' => 'challenge',
                                'prioridade' => 'alta',
                                'acao' => [
                                    'tipo' => 'navegar',
                                    'rota' => '/desafio/grupo/convite/' . $conviteId,
                                    'parametros' => ['convite_id' => $conviteId, 'desafio_id' => $desafioId]
                                ]
                            ]
                        );
                        $idsConvidadosNotificados[] = $convidadoId;
                    }
                }
            }

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                if (!empty($idsConvidadosNotificados)) {
                    NotificacaoHelper::publicarEvento('desafio_grupo.convite_enviado', [
                        'entidade_tipo' => 'desafio_grupo_convite',
                        'entidade_id' => $conviteId,
                        'nome_lider' => $liderNome,
                        'conteudo_nome' => $desafio['nome'] ?? '',
                        'dedup_key' => 'desafio_grupo_convite:' . $conviteId,
                        'cta_url' => '/desafio/grupo/convite/' . $conviteId,
                        'acao' => [
                            'tipo' => 'navegar',
                            'rota' => '/desafio/grupo/convite/' . $conviteId,
                            'parametros' => ['convite_id' => $conviteId, 'desafio_id' => $desafioId],
                        ],
                    ], $idsConvidadosNotificados);
                }
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper desafio_grupo.convite_enviado: ' . $e->getMessage());
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'desafio_id' => $desafioId
            ], 'Convite criado com sucesso', 201);

        } catch (Exception $e) {
            error_log('Erro ao criar convite: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao criar convite', 500);
        }
    }

    /**
     * Aceita ou rejeita um convite
     * POST /api/desafio/grupo/convite/{id}/responder
     */
    public function responderConvite($request, $response, $args)
    {
        try {
            $conviteId = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($conviteId <= 0) {
                return $this->respostaErro($response, 'ID do convite inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem responder convites', 403);
            }

            $dados = $request->getParsedBody();
            $acao = isset($dados['acao']) ? strtolower(trim($dados['acao'])) : '';

            if (!in_array($acao, ['aceitar', 'rejeitar'])) {
                return $this->respostaErro($response, 'Ação inválida. Use "aceitar" ou "rejeitar"', 400);
            }

            $desafioGrupoModel = new DesafioGrupo();
            
            // Verificar se o convite existe
            $convite = $desafioGrupoModel->buscarConvite($conviteId);
            if (!$convite) {
                return $this->respostaErro($response, 'Convite não encontrado', 404);
            }

            // Verificar se o usuário é o líder
            $ehLider = ($convite['lider_id'] == $usuarioId);
            
            // Verificar status do membro diretamente na tabela
            $statusMembro = $desafioGrupoModel->buscarStatusMembro($conviteId, $usuarioId);
            
            // Se não é líder e não tem status na tabela, não tem permissão
            if (!$ehLider && empty($statusMembro)) {
                return $this->respostaErro($response, 'Você não foi convidado para este grupo', 403);
            }

            // Se o usuário está tentando aceitar o próprio convite
            if (!$ehLider && $acao === 'aceitar') {
                // Verificar se já está aceito
                if ($statusMembro === 'aceito') {
                    return $this->respostaSucesso($response, [
                        'convite_id' => $conviteId,
                        'acao' => $acao
                    ], 'Você já está neste grupo');
                }
                
                // Verificar se está pendente ou solicitado
                if (!in_array($statusMembro, ['pendente', 'solicitado'])) {
                    return $this->respostaErro($response, 'Você não tem um convite pendente para aceitar', 400);
                }
            }

            $sucesso = false;
            $mensagem = '';

            if ($acao === 'aceitar') {
                $sucesso = $desafioGrupoModel->aceitarConvite($conviteId, $usuarioId);
                $mensagem = 'Convite aceito com sucesso';
            } else {
                // Só pode rejeitar se for o próprio convite
                if ($ehLider) {
                    return $this->respostaErro($response, 'Líder não pode rejeitar o próprio grupo', 400);
                }
                $sucesso = $desafioGrupoModel->rejeitarConvite($conviteId, $usuarioId);
                $mensagem = 'Convite rejeitado';
            }

            if (!$sucesso) {
                error_log("Erro ao processar resposta do convite. Convite: {$conviteId}, Usuário: {$usuarioId}, Ação: {$acao}, Status atual: " . ($statusMembro ?? 'null'));
                return $this->respostaErro($response, 'Erro ao processar resposta do convite. Verifique se você foi convidado e se o convite ainda está pendente.', 500);
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'acao' => $acao
            ], $mensagem);

        } catch (Exception $e) {
            error_log('Erro ao responder convite: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao responder convite', 500);
        }
    }

    /**
     * Líder aceita um membro pendente
     * POST /api/desafio/grupo/convite/{convite_id}/aceitar-membro/{membro_id}
     */
    public function liderAceitarMembro($request, $response, $args)
    {
        try {
            $conviteId = (int)($args['convite_id'] ?? 0);
            $membroId = (int)($args['membro_id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($conviteId <= 0 || $membroId <= 0) {
                return $this->respostaErro($response, 'IDs inválidos', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem aceitar membros', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            
            // Verificar se o convite existe
            $convite = $desafioGrupoModel->buscarConvite($conviteId);
            if (!$convite) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            // Verificar se o usuário é o líder
            if ($convite['lider_id'] != $usuarioId) {
                return $this->respostaErro($response, 'Apenas o líder pode aceitar membros', 403);
            }

            // Aceitar o membro
            $sucesso = $desafioGrupoModel->liderAceitarMembro($conviteId, $membroId, $usuarioId);

            if (!$sucesso) {
                return $this->respostaErro($response, 'Erro ao aceitar membro. Verifique se o membro está pendente.', 500);
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'membro_id' => $membroId
            ], 'Membro aceito com sucesso');

        } catch (Exception $e) {
            error_log('Erro ao líder aceitar membro: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao aceitar membro', 500);
        }
    }

    /**
     * Líder rejeita um membro pendente ou solicitado.
     * Altera o status para 'recusado' e mantém o registro (não exclui).
     * POST /api/desafio/grupo/convite/{convite_id}/rejeitar-membro/{membro_id}
     */
    public function liderRejeitarMembro($request, $response, $args)
    {
        try {
            $conviteId = (int)($args['convite_id'] ?? 0);
            $membroId = (int)($args['membro_id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($conviteId <= 0 || $membroId <= 0) {
                return $this->respostaErro($response, 'IDs inválidos', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem rejeitar membros', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $convite = $desafioGrupoModel->buscarConvite($conviteId);
            if (!$convite) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            if ($convite['lider_id'] != $usuarioId) {
                return $this->respostaErro($response, 'Apenas o líder pode rejeitar membros', 403);
            }

            $sucesso = $desafioGrupoModel->rejeitarConvite($conviteId, $membroId);

            if (!$sucesso) {
                return $this->respostaErro($response, 'Erro ao rejeitar membro. Verifique se o membro está pendente ou solicitado.', 400);
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'membro_id' => $membroId
            ], 'Convite rejeitado');

        } catch (Exception $e) {
            error_log('Erro ao líder rejeitar membro: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao rejeitar membro', 500);
        }
    }

    /**
     * Líder remove um membro do grupo
     * Aceita desafio_id ou convite_id no parâmetro {id}
     * POST /api/desafio/grupo/convite/{id}/remover-membro/{membro_id}
     * 
     * Se passar desafio_id, busca automaticamente o grupo do líder para aquele desafio
     */
    public function liderRemoverMembro($request, $response, $args)
    {
        try {
            $id = (int)($args['id'] ?? 0);
            $membroId = (int)($args['membro_id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($id <= 0 || $membroId <= 0) {
                return $this->respostaErro($response, 'IDs inválidos', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem remover membros', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $conviteId = null;
            
            // Primeiro, tentar buscar como convite_id
            $convite = $desafioGrupoModel->buscarConvite($id);
            if ($convite) {
                $conviteId = $id;
            } else {
                // Se não encontrou, tentar buscar como desafio_id (buscar grupo do líder)
                $conviteId = $desafioGrupoModel->buscarConviteIdPorDesafioComoLider($id, $usuarioId);
                if (!$conviteId) {
                    return $this->respostaErro($response, 'Grupo não encontrado para este desafio ou você não é líder de nenhum grupo deste desafio', 404);
                }
                $convite = $desafioGrupoModel->buscarConvite($conviteId);
            }

            if (!$convite) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            // Verificar se é o líder
            if ((int)$convite['lider_id'] !== $usuarioId) {
                return $this->respostaErro($response, 'Apenas o líder pode remover membros', 403);
            }

            // Remover membro
            $sucesso = $desafioGrupoModel->removerMembro($conviteId, $usuarioId, $membroId);

            if (!$sucesso) {
                $erro = $desafioGrupoModel->getUltimoErro();
                if ($erro && isset($erro['message'])) {
                    return $this->respostaErro($response, $erro['message'], $erro['status'] ?? 500);
                }
                return $this->respostaErro($response, 'Erro ao remover membro. Tente novamente.', 500);
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'desafio_id' => $convite['desafio_id'],
                'membro_id' => $membroId
            ], 'Membro removido com sucesso');

        } catch (Exception $e) {
            error_log('Erro ao líder remover membro: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao remover membro', 500);
        }
    }

    /**
     * Adiciona novos convidados a um grupo existente
     * POST /api/desafio/grupo/convite/{convite_id}/convidar
     */
    public function convidarMembros($request, $response, $args)
    {
        try {
            $conviteId = (int)($args['convite_id'] ?? $args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($conviteId <= 0) {
                return $this->respostaErro($response, 'ID do convite inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem convidar membros', 403);
            }

            $dados = $request->getParsedBody();
            
            // Validar campos obrigatórios
            $erros = $this->validarCamposObrigatorios($dados, ['convidados']);
            if (!empty($erros)) {
                return $this->respostaErro($response, 'Dados inválidos', 400, $erros);
            }

            $convidados = is_array($dados['convidados']) ? $dados['convidados'] : [];
            $convidados = array_values(array_unique(array_map('intval', $convidados)));
            $convidados = array_values(array_filter($convidados, function ($id) use ($usuarioId) {
                return $id > 0 && $id !== (int)$usuarioId;
            }));

            if (empty($convidados)) {
                return $this->respostaErro($response, 'Informe pelo menos um convidado válido (diferente do líder).', 400);
            }

            // Buscar dados do grupo
            $desafioGrupoModel = new DesafioGrupo();
            $convite = $desafioGrupoModel->buscarConvite($conviteId);
            
            if (!$convite) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            // Verificar se é o líder
            if ((int)$convite['lider_id'] !== $usuarioId) {
                return $this->respostaErro($response, 'Apenas o líder pode adicionar convidados', 403);
            }

            // Buscar dados do desafio para notificações
            $desafioModel = new Desafio();
            $desafio = $desafioModel->buscarPorId($convite['desafio_id']);

            if (!$desafio) {
                return $this->respostaErro($response, 'Desafio não encontrado', 404);
            }

            // Adicionar convidados
            $adicionados = $desafioGrupoModel->adicionarConvidados($conviteId, $usuarioId, $convidados);

            if ($adicionados === false) {
                $erro = $desafioGrupoModel->getUltimoErro();
                if ($erro && isset($erro['message'])) {
                    return $this->respostaErro($response, $erro['message'], $erro['status'] ?? 500);
                }
                return $this->respostaErro($response, 'Erro ao adicionar convidados. Tente novamente.', 500);
            }

            if ($adicionados <= 0) {
                return $this->respostaErro($response, 'Nenhum convidado foi adicionado. Verifique se já estão no grupo ou se há vagas disponíveis.', 400);
            }

            // Enviar notificações para os convidados adicionados
            $notificacaoModel = new Notificacao();
            $clienteModel = new Cliente();
            $lider = $clienteModel->buscarPorId($usuarioId);
            $liderNome = trim(($lider['nome'] ?? '') . ' ' . ($lider['apelido'] ?? ''));
            $idsConvidadosNotificados = [];
            
            foreach ($convidados as $convidadoId) {
                $convidadoId = (int)$convidadoId;
                if ($convidadoId != $usuarioId && $convidadoId > 0) {
                    $clienteConvidado = $clienteModel->buscarPorId($convidadoId);
                    if ($clienteConvidado && isset($clienteConvidado['operador_id'])) {
                        $notificacaoModel->criar(
                            $convidadoId,
                            (int)$clienteConvidado['operador_id'],
                            [
                                'titulo' => 'Convite para Desafio em Grupo',
                                'subtitulo' => $desafio['nome'],
                                'mensagem' => $liderNome . ' convidou você para participar do desafio "' . $desafio['nome'] . '"',
                                'tipo' => 'desafio_grupo',
                                'icone' => 'challenge',
                                'prioridade' => 'alta',
                                'acao' => [
                                    'tipo' => 'navegar',
                                    'rota' => '/desafio/grupo/convite/' . $conviteId,
                                    'parametros' => ['convite_id' => $conviteId, 'desafio_id' => $convite['desafio_id']]
                                ]
                            ]
                        );
                        $idsConvidadosNotificados[] = $convidadoId;
                    }
                }
            }

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
            try {
                require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                if (!empty($idsConvidadosNotificados)) {
                    NotificacaoHelper::publicarEvento('desafio_grupo.convite_enviado', [
                        'entidade_tipo' => 'desafio_grupo_convite',
                        'entidade_id' => $conviteId,
                        'nome_lider' => $liderNome,
                        'conteudo_nome' => $desafio['nome'] ?? '',
                        'dedup_key' => 'desafio_grupo_convite:' . $conviteId . ':novos:' . md5(implode(',', $idsConvidadosNotificados)),
                        'cta_url' => '/desafio/grupo/convite/' . $conviteId,
                        'acao' => [
                            'tipo' => 'navegar',
                            'rota' => '/desafio/grupo/convite/' . $conviteId,
                            'parametros' => ['convite_id' => $conviteId, 'desafio_id' => $convite['desafio_id']],
                        ],
                    ], $idsConvidadosNotificados);
                }
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper desafio_grupo.convite_enviado (convidarMembros): ' . $e->getMessage());
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'desafio_id' => $convite['desafio_id'],
                'convidados_adicionados' => $adicionados
            ], "{$adicionados} convidado(s) adicionado(s) com sucesso", 200);

        } catch (Exception $e) {
            error_log('Erro ao convidar membros: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao convidar membros', 500);
        }
    }

    /**
     * Solicita entrada em um grupo
     * POST /api/desafio/grupo/convite/{id}/solicitar
     */
    public function solicitarEntrada($request, $response, $args)
    {
        try {
            $conviteId = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($conviteId <= 0) {
                return $this->respostaErro($response, 'ID do convite inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem solicitar entrada', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            
            // Verificar se o convite existe
            $convite = $desafioGrupoModel->buscarConvite($conviteId);
            if (!$convite) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            // Verificar se já é membro
            if ($desafioGrupoModel->isMembro($conviteId, $usuarioId)) {
                return $this->respostaErro($response, 'Você já é membro deste grupo', 400);
            }

            $sucesso = $desafioGrupoModel->solicitarEntrada($conviteId, $usuarioId);

            if (!$sucesso) {
                return $this->respostaErro($response, 'Erro ao solicitar entrada no grupo. Você já possui uma solicitação pendente.', 400);
            }

            // Enviar notificação para o líder
            $clienteModel = new Cliente();
            $solicitante = $clienteModel->buscarPorId($usuarioId);
            $lider = $clienteModel->buscarPorId($convite['lider_id']);

            if ($solicitante && $lider && isset($lider['operador_id'])) {
                $notificacaoModel = new Notificacao();
                $solicitanteNome = trim(($solicitante['nome'] ?? '') . ' ' . ($solicitante['apelido'] ?? ''));
                
                $notificacaoModel->criar(
                    (int)$convite['lider_id'],
                    (int)$lider['operador_id'],
                    [
                        'titulo' => 'Solicitação de Entrada no Grupo',
                        'subtitulo' => $convite['desafio_nome'],
                        'mensagem' => $solicitanteNome . ' solicitou entrada no grupo do desafio "' . $convite['desafio_nome'] . '"',
                        'tipo' => 'desafio_grupo',
                        'icone' => 'users',
                        'prioridade' => 'media',
                        'acao' => [
                            'tipo' => 'navegar',
                            'rota' => '/desafio/grupo/convite/' . $conviteId,
                            'parametros' => ['convite_id' => $conviteId]
                        ]
                    ]
                );

                // Motor multi-canal (em paralelo, nao quebra o fluxo legado)
                try {
                    require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
                    NotificacaoHelper::publicarEvento('desafio_grupo.solicitacao_entrada', [
                        'entidade_tipo' => 'desafio_grupo_convite',
                        'entidade_id' => $conviteId,
                        'nome_colaborador' => $solicitanteNome,
                        'conteudo_nome' => $convite['desafio_nome'] ?? '',
                        'dedup_key' => 'desafio_grupo_solicitacao:' . $conviteId . ':' . $usuarioId,
                        'cta_url' => '/desafio/grupo/convite/' . $conviteId,
                        'acao' => [
                            'tipo' => 'navegar',
                            'rota' => '/desafio/grupo/convite/' . $conviteId,
                            'parametros' => ['convite_id' => $conviteId],
                        ],
                    ], [(int)$convite['lider_id']]);
                } catch (\Throwable $e) {
                    error_log('NotificacaoHelper desafio_grupo.solicitacao_entrada: ' . $e->getMessage());
                }
            }

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId
            ], 'Solicitação de entrada enviada');

        } catch (Exception $e) {
            error_log('Erro ao solicitar entrada: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao solicitar entrada', 500);
        }
    }

    /**
     * Sai de um grupo
     * Aceita convite_id ou desafio_id no parâmetro {id}
     * POST /api/desafio/grupo/convite/{id}/sair
     * 
     * Se passar desafio_id, busca automaticamente o grupo do usuário para aquele desafio
     * Funciona para: líder (transfere liderança), membro (remove), pendente/solicitado (cancela)
     */
    public function sairDoGrupo($request, $response, $args)
    {
        try {
            $id = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($id <= 0) {
                return $this->respostaErro($response, 'ID inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem sair de grupos', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $conviteId = null;
            
            // Primeiro, tentar buscar como convite_id
            $convite = $desafioGrupoModel->buscarConvite($id);
            if ($convite) {
                $conviteId = $id;
            } else {
                // Se não encontrou, tentar buscar como desafio_id
                $conviteId = $desafioGrupoModel->buscarConviteIdPorDesafio($id, $usuarioId);
                if (!$conviteId) {
                    return $this->respostaErro($response, 'Grupo não encontrado para este desafio ou você não está em nenhum grupo deste desafio', 404);
                }
                $convite = $desafioGrupoModel->buscarConvite($conviteId);
            }

            if (!$convite) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            // Verificar se é líder
            $ehLider = ($convite['lider_id'] == $usuarioId);
            
            // Buscar status do usuário no grupo
            $statusMembro = $desafioGrupoModel->buscarStatusMembro($conviteId, $usuarioId);
            
            $ehMembro = ($statusMembro === 'aceito');
            $ehPendente = ($statusMembro === 'pendente');
            $ehSolicitado = ($statusMembro === 'solicitado');
            
            // Se não é líder nem tem status na tabela de membros, não pode sair
            if (!$ehLider && empty($statusMembro)) {
                return $this->respostaErro($response, 'Você não está neste grupo', 400);
            }

            // Se for pendente ou solicitado: remover completamente (DELETE)
            if ($ehPendente || $ehSolicitado) {
                // Usar o método removerMembro do model que já faz DELETE
                // Mas primeiro precisamos verificar se o usuário é líder ou não
                // Como é pendente/solicitado, não é líder, então podemos usar um método auxiliar
                try {
                    require_once __DIR__ . '/../config/database.php';
                    $pdo = getDatabase();
                    
                    $pdo->beginTransaction();
                    
                    // Remover completamente o membro (DELETE)
                    $sql = "DELETE FROM desafio_grupo_membros 
                           WHERE convite_id = :convite_id AND usuario_id = :usuario_id";
                    $stmt = $pdo->prepare($sql);
                    $sucesso = $stmt->execute([
                        'convite_id' => $conviteId,
                        'usuario_id' => $usuarioId
                    ]);
                    
                    if ($sucesso) {
                        // Atualizar status do convite verificando se ainda há membros
                        $sqlCheck = "SELECT COUNT(*) as total FROM desafio_grupo_membros 
                                    WHERE convite_id = :convite_id AND status = 'aceito'";
                        $stmtCheck = $pdo->prepare($sqlCheck);
                        $stmtCheck->execute(['convite_id' => $conviteId]);
                        $resultado = $stmtCheck->fetch(PDO::FETCH_ASSOC);
                        $totalAceitos = (int)($resultado['total'] ?? 0);
                        
                        // Se não há mais membros aceitos, manter status como pendente
                        // Se há membros aceitos, atualizar para ativo se necessário
                        if ($totalAceitos > 0) {
                            $sqlUpdate = "UPDATE desafio_grupo_convites 
                                         SET status = 'ativo' 
                                         WHERE id = :convite_id AND status = 'pendente'";
                            $stmtUpdate = $pdo->prepare($sqlUpdate);
                            $stmtUpdate->execute(['convite_id' => $conviteId]);
                        }
                    }
                    
                    $pdo->commit();
                } catch (Exception $e) {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Erro ao remover convite recusado: ' . $e->getMessage());
                    $sucesso = false;
                }
                
                if (!$sucesso) {
                    return $this->respostaErro($response, 'Erro ao recusar convite', 500);
                }
                
                return $this->respostaSucesso($response, [
                    'convite_id' => $conviteId,
                    'desafio_id' => $convite['desafio_id'],
                    'acao' => 'convite_recusado'
                ], $ehPendente ? 'Convite recusado' : 'Solicitação cancelada');
            }

            // Se for líder ou membro, usar o método existente (que transfere liderança se necessário)
            $sucesso = $desafioGrupoModel->sairDoGrupo($conviteId, $usuarioId);

            if (!$sucesso) {
                return $this->respostaErro($response, 'Erro ao sair do grupo', 500);
            }

            $mensagem = $ehLider ? 'Você saiu do grupo. Liderança transferida ou grupo removido.' : 'Você saiu do grupo';

            return $this->respostaSucesso($response, [
                'convite_id' => $conviteId,
                'desafio_id' => $convite['desafio_id'],
                'acao' => $ehLider ? 'lider_saiu' : 'membro_saiu'
            ], $mensagem);

        } catch (Exception $e) {
            error_log('Erro ao sair do grupo: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao sair do grupo', 500);
        }
    }

    /**
     * Lista grupos do usuário (mostrando se é líder, membro ou pendente)
     * Retorna apenas grupos onde o usuário é líder ou membro aceito
     * GET /api/desafio/grupo/convites
     */
    public function listarGrupos($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem ver grupos', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $grupos = $desafioGrupoModel->listarGruposUsuario($usuarioId);

            return $this->respostaSucesso($response, [
                'grupos' => $grupos,
                'total' => count($grupos)
            ]);

        } catch (Exception $e) {
            error_log('Erro ao listar grupos: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar grupos', 500);
        }
    }

    /**
     * Lista TODOS os grupos do usuário (líder, membro, pendente, solicitado)
     * Inclui integrantes, status de aceitação e se é líder ou membro
     * GET /api/desafio/grupo/meus-grupos
     */
    public function listarTodosGrupos($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem ver grupos', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $grupos = $desafioGrupoModel->listarTodosGruposUsuario($usuarioId);

            return $this->respostaSucesso($response, [
                'grupos' => $grupos,
                'total' => count($grupos)
            ]);

        } catch (Exception $e) {
            error_log('Erro ao listar todos os grupos: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar grupos', 500);
        }
    }

    /**
     * Lista grupos de um desafio específico
     * GET /api/desafio/grupo/desafio/{desafio_id}
     */
    public function listarGruposPorDesafio($request, $response, $args)
    {
        try {
            $desafioId = (int)($args['desafio_id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($desafioId <= 0) {
                return $this->respostaErro($response, 'ID do desafio inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem ver grupos', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $grupos = $desafioGrupoModel->listarGruposPorDesafio($desafioId, $usuarioId);

            if ($grupos === false) {
                return $this->respostaSucesso($response, false);
            }

            return $this->respostaSucesso($response, [
                'grupos' => $grupos,
                'total' => count($grupos)
            ]);

        } catch (Exception $e) {
            error_log('Erro ao listar grupos por desafio: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar grupos', 500);
        }
    }

    /**
     * Busca detalhes de um grupo específico
     * GET /api/desafio/grupo/convite/{id}
     * Aceita tanto convite_id quanto desafio_id (se houver apenas um grupo para o desafio)
     */
    public function buscarGrupo($request, $response, $args)
    {
        try {
            $id = (int)($args['id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($id <= 0) {
                return $this->respostaErro($response, 'ID inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem ver grupos', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            
            // Primeiro, tentar buscar como convite_id
            $grupo = $desafioGrupoModel->buscarConvite($id);
            
            // Se não encontrou, tentar buscar como desafio_id (se houver apenas um grupo)
            if (!$grupo) {
                $grupos = $desafioGrupoModel->listarGruposPorDesafio($id, $usuarioId);
                if ($grupos !== false && count($grupos) === 1) {
                    // Se houver apenas um grupo, buscar detalhes completos
                    $grupo = $desafioGrupoModel->buscarConvite($grupos[0]['convite_id']);
                }
            }

            if (!$grupo) {
                return $this->respostaErro($response, 'Grupo não encontrado', 404);
            }

            // Verificar se o usuário tem acesso (é líder ou membro)
            $temAcesso = false;
            if ($grupo['lider_id'] == $usuarioId) {
                $temAcesso = true;
            } else {
                foreach ($grupo['membros'] as $membro) {
                    if ($membro['usuario_id'] == $usuarioId) {
                        $temAcesso = true;
                        break;
                    }
                }
            }

            if (!$temAcesso) {
                return $this->respostaErro($response, 'Você não tem acesso a este grupo', 403);
            }

            // Adicionar informação do status do usuário no grupo
            $grupo['meu_status'] = ($grupo['lider_id'] == $usuarioId) ? 'lider' : null;
            foreach ($grupo['membros'] as $membro) {
                if ($membro['usuario_id'] == $usuarioId) {
                    $grupo['meu_status'] = $membro['status'];
                    break;
                }
            }

            return $this->respostaSucesso($response, $grupo);

        } catch (Exception $e) {
            error_log('Erro ao buscar grupo: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao buscar grupo', 500);
        }
    }

    /**
     * Busca detalhes completos do grupo com membros formatados
     * GET /api/desafio/grupo/convite/{convite_id}/membros
     */
    public function buscarDetalhesMembros($request, $response, $args)
    {
        try {
            $conviteId = (int)($args['convite_id'] ?? 0);
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');

            if ($conviteId <= 0) {
                return $this->respostaErro($response, 'ID do convite inválido', 400);
            }

            if ($usuarioTipo !== 'cliente') {
                return $this->respostaErro($response, 'Apenas clientes podem ver grupos', 403);
            }

            $desafioGrupoModel = new DesafioGrupo();
            $detalhes = $desafioGrupoModel->buscarDetalhesGrupoComMembros($conviteId, $usuarioId);

            if (!$detalhes) {
                return $this->respostaErro($response, 'Grupo não encontrado ou você não tem permissão para visualizar', 404);
            }

            return $this->respostaSucesso($response, $detalhes, 'Dados do grupo carregados com sucesso');

        } catch (Exception $e) {
            error_log('Erro ao buscar detalhes do grupo: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao buscar detalhes do grupo', 500);
        }
    }
}
