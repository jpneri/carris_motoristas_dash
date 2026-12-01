<?php
/**
 * Controller de Preferencias de Notificacao do usuario autenticado (cliente).
 *
 * GET  /api/notificacoes/preferencias        -> lista preferencias atuais
 * PUT  /api/notificacoes/preferencias        -> upsert preferencias
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/NotificacaoPreferencia.php';

class NotificacaoPreferenciaController extends ApiBaseController
{
    /**
     * GET /api/notificacoes/preferencias
     */
    public function listar($request, $response, $args)
    {
        $usuarioId = (int)$request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');

        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Preferencias disponiveis apenas para clientes', 403);
        }

        try {
            $model = new NotificacaoPreferencia();
            $dados = $model->listarPorUsuario($usuarioId);

            return $this->respostaSucesso($response, [
                'preferencias' => $dados
            ], 'Preferencias obtidas com sucesso');
        } catch (Exception $e) {
            error_log('Erro ao listar preferencias: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar preferencias', 500);
        }
    }

    /**
     * PUT /api/notificacoes/preferencias
     *
     * Contrato MINIMO usado pelo app mobile:
     *   { "preferencias": [
     *      { "evento": "<string>", "canal": "push|email", "ativo": true|false }
     *   ] }
     *
     * Contrato COMPLETO (campos opcionais usados, por ex., por uma tela
     * de "horario silencioso" no app):
     *   { "preferencias": [
     *      { "evento": "*", "canal": "email", "ativo": true,
     *        "quiet_inicio": "22:00:00", "quiet_fim": "07:00:00",
     *        "timezone": "Europe/Lisbon" }
     *   ] }
     *
     * Os campos opcionais (quiet_inicio, quiet_fim, timezone) so sao
     * tocados na BD quando estao presentes no payload. Se o cliente nao
     * envia, o servidor preserva o valor anterior - permitindo PUTs
     * minimos a cada toggle de canal.
     *
     * Canais aceitos: in_app, inbox, push, email.
     * Use evento = "*" para definir um padrao geral por canal.
     */
    public function atualizar($request, $response, $args)
    {
        $usuarioId = (int)$request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');

        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Preferencias disponiveis apenas para clientes', 403);
        }

        $dados = $request->getParsedBody();
        if (empty($dados['preferencias']) || !is_array($dados['preferencias'])) {
            return $this->respostaErro($response, 'Campo "preferencias" deve ser um array', 400);
        }

        $model = new NotificacaoPreferencia();
        $pdo = getDatabase();
        $atualizadas = 0;
        $erros = 0;
        $detalhesErros = [];

        $emTransacao = false;
        try {
            $pdo->beginTransaction();
            $emTransacao = true;

            foreach ($dados['preferencias'] as $idx => $pref) {
                if (!is_array($pref) || empty($pref['evento']) || empty($pref['canal'])) {
                    $erros++;
                    $detalhesErros[] = [
                        'indice' => $idx,
                        'motivo' => 'campos obrigatorios ausentes (evento, canal)',
                    ];
                    continue;
                }

                $canal = trim((string)$pref['canal']);
                if (!in_array($canal, NotificacaoPreferencia::CANAIS_VALIDOS, true)) {
                    $erros++;
                    $detalhesErros[] = [
                        'indice' => $idx,
                        'motivo' => 'canal invalido (use in_app|inbox|push|email)',
                        'canal' => $canal,
                    ];
                    continue;
                }

                $payload = [
                    'usuario_id' => $usuarioId,
                    'evento' => trim((string)$pref['evento']),
                    'canal' => $canal,
                    'ativo' => isset($pref['ativo']) ? (bool)$pref['ativo'] : true,
                ];
                // Campos opcionais: so passa para o model se vieram no payload.
                // Assim, o UPSERT incremental preserva valores existentes.
                if (array_key_exists('quiet_inicio', $pref)) {
                    $payload['quiet_inicio'] = $pref['quiet_inicio'];
                }
                if (array_key_exists('quiet_fim', $pref)) {
                    $payload['quiet_fim'] = $pref['quiet_fim'];
                }
                if (array_key_exists('timezone', $pref)) {
                    $payload['timezone'] = $pref['timezone'];
                }

                if ($model->atualizar($payload)) {
                    $atualizadas++;
                } else {
                    $erros++;
                    $detalhesErros[] = [
                        'indice' => $idx,
                        'motivo' => 'falha ao gravar na BD',
                        'evento' => $payload['evento'],
                        'canal' => $payload['canal'],
                    ];
                }
            }

            $pdo->commit();
            $emTransacao = false;

            return $this->respostaSucesso($response, [
                'atualizadas' => $atualizadas,
                'erros' => $erros,
                'detalhes_erros' => $detalhesErros,
            ], 'Preferencias atualizadas');
        } catch (Exception $e) {
            if ($emTransacao) {
                try { $pdo->rollBack(); } catch (Exception $ignored) {}
            }
            error_log('Erro ao atualizar preferencias: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao atualizar preferencias', 500);
        }
    }
}
