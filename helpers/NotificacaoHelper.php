<?php
/**
 * Helper principal do motor de notificacoes multi-canal.
 *
 * Responsabilidades:
 *  - publicar evento de dominio (1 evento -> N dispatches -> M canais)
 *  - aplicar matriz padrao de canais por evento
 *  - aplicar preferencias do usuario (opt-in/opt-out e quiet hours)
 *  - aplicar deduplicacao por dedup_key dentro de janela
 *  - registrar tudo em fila persistente para o cron worker
 *
 * Sem efeitos colaterais de envio: o envio real ocorre no cron via
 * NotificacaoQueueHelper.
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/../config/notificacao.php';
require_once __DIR__ . '/../models/NotificacaoEvento.php';
require_once __DIR__ . '/../models/NotificacaoDispatch.php';
require_once __DIR__ . '/../models/NotificacaoCanal.php';
require_once __DIR__ . '/../models/NotificacaoTemplate.php';
require_once __DIR__ . '/../models/NotificacaoPreferencia.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/TemplateRendererHelper.php';

class NotificacaoHelper
{
    /**
     * Matriz padrao de canais por evento.
     * Pode ser sobrescrito por preferencias de usuario.
     */
    /**
     * Chaves de evento registadas na matriz (fonte única para UI / validação de templates).
     *
     * @return list<string>
     */
    public static function chavesEventoMatriz(): array
    {
        return array_keys(self::matrizCanais());
    }

    private static function matrizCanais(): array
    {
        return [
            // ====== Conteudo ======
            'content.feedback_published' => ['canais' => ['in_app', 'push'], 'prioridade' => 'media', 'requer_acao' => false],
            'content.quiz_published'     => ['canais' => ['in_app', 'push'], 'prioridade' => 'media', 'requer_acao' => false],
            'content.desafio_published'  => ['canais' => ['in_app', 'push'], 'prioridade' => 'media', 'requer_acao' => false],
            'content.expiracao_risco'    => ['canais' => ['in_app', 'push', 'email'], 'prioridade' => 'alta', 'requer_acao' => true],
            'content.concluido'          => ['canais' => ['in_app'], 'prioridade' => 'baixa', 'requer_acao' => false],

            'formacao.published'         => ['canais' => ['in_app', 'push'], 'prioridade' => 'media', 'requer_acao' => false],
            'formacao.inscricao_pendente'=> ['canais' => ['in_app', 'push'], 'prioridade' => 'alta',  'requer_acao' => true],

            // ====== Desafio em grupo ======
            'desafio_grupo.convite_enviado'           => ['canais' => ['in_app', 'push'], 'prioridade' => 'alta',  'requer_acao' => true],
            'desafio_grupo.solicitacao_entrada'       => ['canais' => ['in_app', 'push'], 'prioridade' => 'media', 'requer_acao' => true],
            'desafio_grupo.membro_aprovado'           => ['canais' => ['in_app'],         'prioridade' => 'media', 'requer_acao' => false],
            'desafio_grupo.membro_removido'           => ['canais' => ['in_app'],         'prioridade' => 'media', 'requer_acao' => false],
            'desafio_grupo.equipe_cheia'              => ['canais' => ['in_app'],         'prioridade' => 'media', 'requer_acao' => false],
            'desafio_grupo.aguardando_correcao_admin' => ['canais' => ['in_app'],         'prioridade' => 'alta',  'requer_acao' => true],

            // ====== Recompensa / Loja ======
            'recompensa.publicada' => ['canais' => ['in_app', 'push'], 'prioridade' => 'baixa', 'requer_acao' => false],
            'recompensa.escassez'  => ['canais' => ['in_app', 'push'], 'prioridade' => 'media', 'requer_acao' => false],
            'recompensa.promocao'  => ['canais' => ['in_app', 'push', 'email'], 'prioridade' => 'baixa', 'requer_acao' => false],

            // ====== Trocas ======
            'troca.status_confirmado'    => ['canais' => ['in_app'], 'prioridade' => 'media', 'requer_acao' => false],
            'troca.status_disponivel'    => ['canais' => ['in_app', 'push', 'email'], 'prioridade' => 'alta', 'requer_acao' => true],
            'troca.status_retirada'      => ['canais' => ['in_app'], 'prioridade' => 'baixa', 'requer_acao' => false],
            'troca.presente_automatico'  => ['canais' => ['in_app', 'email'], 'prioridade' => 'alta', 'requer_acao' => true],
            'troca.retirada_prazo_alerta'=> ['canais' => ['in_app', 'push', 'email'], 'prioridade' => 'alta', 'requer_acao' => true],

            // ====== Wallet ======
            'wallet.expiracao_iminente' => ['canais' => ['in_app', 'push', 'email'], 'prioridade' => 'alta',  'requer_acao' => true],
            'wallet.saldo_expirado'     => ['canais' => ['in_app', 'push'],          'prioridade' => 'media', 'requer_acao' => false],

            // ====== Usuario / Auth ======
            'user.account_approved'         => ['canais' => ['email', 'in_app'], 'prioridade' => 'alta', 'requer_acao' => true],
            'user.activation_reminder_due'  => ['canais' => ['email'],            'prioridade' => 'alta', 'requer_acao' => true],
            'user.password_reset_requested' => ['canais' => ['email'],            'prioridade' => 'alta', 'requer_acao' => true],
            'user.password_changed'         => ['canais' => ['email'],            'prioridade' => 'media','requer_acao' => false],

            // ====== Dashboard / Broadcast ======
            'dashboard.broadcast_colaboradores' => ['canais' => ['in_app'], 'prioridade' => 'media', 'requer_acao' => false],
            'dashboard.campanha'                => ['canais' => ['in_app', 'push', 'email'], 'prioridade' => 'media', 'requer_acao' => false],
        ];
    }

    /**
     * Publica um evento de dominio no motor multi-canal.
     *
     * NUNCA lanca excecao para o caller (gatilho legado nao pode quebrar).
     * Em caso de erro, registra log e retorna null.
     *
     * @param string $evento Chave do evento (ex: content.quiz_published)
     * @param array $payload Dados/variaveis para template
     *                       Pode conter chaves: entidade_tipo, entidade_id, ator_id, operador_id,
     *                       dedup_key, prioridade, requer_acao, canais (override),
     *                       cta_url, payload_extra. Outras chaves sao usadas como variaveis de template.
     * @param array $destinatarios Lista de destinatarios.
     *                       Cada item: int (usuario_id) ou array com chaves:
     *                       [usuario_id, email?, push_token?, primeiro_nome?, variaveis?]
     * @param array $opts [agendado_para?, expira_em?, override_canais?, locale?]
     * @return int|null ID do evento criado (ou null em erro)
     */
    public static function publicarEvento(
        string $evento,
        array $payload = [],
        array $destinatarios = [],
        array $opts = []
    ): ?int {
        try {
            $matriz = self::matrizCanais();
            $defEvento = $matriz[$evento] ?? ['canais' => ['in_app'], 'prioridade' => 'media', 'requer_acao' => false];

            $canaisAlvo = $opts['override_canais']
                ?? ($payload['canais'] ?? null)
                ?? $defEvento['canais'];
            $prioridade = $payload['prioridade'] ?? $defEvento['prioridade'] ?? 'media';
            $requerAcao = isset($payload['requer_acao']) ? (bool)$payload['requer_acao'] : !empty($defEvento['requer_acao']);

            // Deduplicacao no nivel de evento (opcional)
            if (!empty($payload['dedup_key'])) {
                $eventoModel = new NotificacaoEvento();
                $janela = (int)notificacaoConfig('dedup_janela_minutos', 60 * 24);
                if ($eventoModel->existeDedup((string)$payload['dedup_key'], $janela)) {
                    error_log('NotificacaoHelper: evento ignorado por dedup ' . $evento . ' / ' . $payload['dedup_key']);
                    return null;
                }
            }

            $eventoModel = new NotificacaoEvento();
            $eventoId = $eventoModel->criar([
                'evento' => $evento,
                'entidade_tipo' => $payload['entidade_tipo'] ?? null,
                'entidade_id' => $payload['entidade_id'] ?? null,
                'ator_id' => $payload['ator_id'] ?? null,
                'operador_id' => $payload['operador_id'] ?? null,
                'payload' => $payload,
                'dedup_key' => $payload['dedup_key'] ?? null,
                'correlacao_id' => $payload['correlacao_id'] ?? null,
            ]);
            if (!$eventoId) {
                error_log('NotificacaoHelper: falha ao criar evento ' . $evento);
                return null;
            }

            $dispatchModel = new NotificacaoDispatch();
            $canalModel = new NotificacaoCanal();
            $prefModel = new NotificacaoPreferencia();
            $clienteModel = new Cliente();

            foreach ($destinatarios as $dest) {
                $info = self::normalizarDestinatario($dest, $clienteModel);
                if ($info === null) {
                    continue;
                }

                // Cria dispatch
                $dispatchId = $dispatchModel->criar([
                    'evento_id' => $eventoId,
                    'destinatario_usuario_id' => $info['usuario_id'],
                    'destinatario_email_snapshot' => $info['email'] ?? null,
                    'prioridade' => $prioridade,
                    'requer_acao' => $requerAcao,
                    'agendado_para' => $opts['agendado_para'] ?? null,
                    'dedup_key' => isset($payload['dedup_key']) ? $payload['dedup_key'] . ':' . $info['usuario_id'] : null,
                    'expira_em' => $opts['expira_em'] ?? null,
                ]);
                if (!$dispatchId) {
                    continue;
                }

                $variaveisRender = array_merge(
                    self::extrairVariaveis($payload),
                    self::variaveisPadraoUsuario($info)
                );

                foreach ($canaisAlvo as $canal) {
                    if (!self::canalHabilitado($prefModel, $info['usuario_id'], $evento, $canal)) {
                        // Cria canal mas marca como ignorado (auditoria)
                        $canalModel->criar([
                            'dispatch_id' => $dispatchId,
                            'canal' => $canal,
                            'template_chave' => $evento,
                            'status' => 'ignorado',
                            'agendado_para' => $opts['agendado_para'] ?? null,
                        ]);
                        continue;
                    }

                    $assunto = null;
                    $corpo = null;
                    $templateChave = $evento;
                    $tplModel = new NotificacaoTemplate();
                    $template = $tplModel->buscarPorChave($evento, $canal, $opts['locale'] ?? notificacaoConfig('locale', 'pt-PT'));
                    if ($template) {
                        // O assunto/titulo nunca leva HTML/quebras (canal=null
                        // = passthrough). O corpo respeita o canal.
                        $assunto = TemplateRendererHelper::render($template['assunto_template'] ?? null, $variaveisRender, null);
                        $corpo = TemplateRendererHelper::render($template['corpo_template'] ?? '', $variaveisRender, $canal);
                    } else {
                        // Fallback: usa payload direto (compatibilidade)
                        $assunto = isset($payload['titulo']) ? (string)$payload['titulo'] : ($payload['assunto'] ?? null);
                        $corpoBruto = $payload['mensagem'] ?? ($payload['corpo'] ?? '');
                        $corpo = is_string($corpoBruto)
                            ? TemplateRendererHelper::transformarValorPorCanal($corpoBruto, $canal)
                            : (string)$corpoBruto;
                    }

                    $ctaUrl = $payload['cta_url'] ?? null;
                    $payloadExtra = $payload['payload_extra'] ?? [];
                    if (!empty($payload['acao']) && empty($payloadExtra['acao'])) {
                        $payloadExtra['acao'] = $payload['acao'];
                    }

                    $canalModel->criar([
                        'dispatch_id' => $dispatchId,
                        'canal' => $canal,
                        'template_chave' => $templateChave,
                        'assunto_render' => $assunto,
                        'corpo_render' => $corpo,
                        'cta_url' => $ctaUrl,
                        'payload_extra' => $payloadExtra,
                        'status' => 'pendente',
                        'agendado_para' => $opts['agendado_para'] ?? null,
                    ]);
                }
            }

            return $eventoId;
        } catch (\Throwable $e) {
            error_log('NotificacaoHelper::publicarEvento erro: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Normaliza um destinatario para um array padrao [usuario_id, email, push_token, primeiro_nome].
     */
    private static function normalizarDestinatario(mixed $dest, Cliente $clienteModel): ?array
    {
        if (is_int($dest) || ctype_digit((string)$dest)) {
            $usuarioId = (int)$dest;
            $cliente = $clienteModel->buscarPorId($usuarioId);
            if (!$cliente) {
                return ['usuario_id' => $usuarioId, 'email' => null, 'push_token' => null, 'primeiro_nome' => null, 'operador_id' => null];
            }
            return [
                'usuario_id' => $usuarioId,
                'email' => $cliente['email'] ?? null,
                'push_token' => $cliente['push_token'] ?? null,
                'primeiro_nome' => $cliente['nome'] ?? null,
                'operador_id' => isset($cliente['operador_id']) ? (int)$cliente['operador_id'] : null,
            ];
        }
        if (is_array($dest) && !empty($dest['usuario_id'])) {
            return [
                'usuario_id' => (int)$dest['usuario_id'],
                'email' => $dest['email'] ?? null,
                'push_token' => $dest['push_token'] ?? null,
                'primeiro_nome' => $dest['primeiro_nome'] ?? null,
                'operador_id' => $dest['operador_id'] ?? null,
            ];
        }
        return null;
    }

    /**
     * Verifica preferencia opt-in/opt-out e quiet hours.
     */
    private static function canalHabilitado(NotificacaoPreferencia $prefModel, int $usuarioId, string $evento, string $canal): bool
    {
        $pref = $prefModel->obter($usuarioId, $evento, $canal);
        if ($pref === false) {
            // Sem preferencia explicita -> ativo por padrao
            return true;
        }
        if (empty($pref['ativo'])) {
            return false;
        }
        if (NotificacaoPreferencia::dentroQuietHours($pref['quiet_inicio'] ?? null, $pref['quiet_fim'] ?? null, $pref['timezone'] ?? 'Europe/Lisbon')) {
            // Eventos criticos nao respeitam quiet (alta prioridade) - deixamos passar
            // Para baixa/media, ignorar
            return false;
        }
        return true;
    }

    /**
     * Extrai apenas as variaveis "uteis" do payload (remove chaves de controle).
     */
    private static function extrairVariaveis(array $payload): array
    {
        $excluir = [
            'entidade_tipo', 'entidade_id', 'ator_id', 'operador_id',
            'dedup_key', 'correlacao_id', 'canais', 'override_canais',
            'prioridade', 'requer_acao', 'cta_url', 'payload_extra', 'acao',
        ];
        $vars = $payload;
        foreach ($excluir as $k) {
            if (array_key_exists($k, $vars)) {
                unset($vars[$k]);
            }
        }
        return $vars;
    }

    /**
     * Variaveis padrao derivadas do destinatario.
     */
    private static function variaveisPadraoUsuario(array $info): array
    {
        $primeiroNome = '';
        if (!empty($info['primeiro_nome'])) {
            $primeiroNome = (string)$info['primeiro_nome'];
            $partes = preg_split('/\s+/', trim($primeiroNome));
            if (!empty($partes)) {
                $primeiroNome = $partes[0];
            }
        }
        return [
            'primeiro_nome' => $primeiroNome,
            'evento_data' => date('d/m/Y H:i'),
        ];
    }

    /**
     * Conveniencia: publica evento broadcast para uma lista de usuario_ids.
     *
     * @param string $evento
     * @param array $payload
     * @param int[] $usuarioIds
     * @param array $opts
     * @return int|null
     */
    public static function publicarEventoUsuarios(string $evento, array $payload, array $usuarioIds, array $opts = []): ?int
    {
        $destinatarios = array_map(fn($id) => (int)$id, $usuarioIds);
        return self::publicarEvento($evento, $payload, $destinatarios, $opts);
    }
}
