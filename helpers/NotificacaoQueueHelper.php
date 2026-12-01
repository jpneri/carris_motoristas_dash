<?php
/**
 * Worker do motor de notificacoes.
 *
 * Responsabilidades:
 *  - buscar lote de canais pendentes
 *  - aplicar lock otimista (status pendente -> enviando)
 *  - rotear para helper de canal correto (in_app/inbox/push/email)
 *  - registrar tentativa em notificacao_tentativas
 *  - marcar status final (enviado/falho/ignorado) e agendar retry com backoff
 *  - recalcular status agregado do dispatch
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/../config/notificacao.php';
require_once __DIR__ . '/../models/NotificacaoCanal.php';
require_once __DIR__ . '/../models/NotificacaoTentativa.php';
require_once __DIR__ . '/../models/NotificacaoDispatch.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/InAppHelper.php';
require_once __DIR__ . '/EmailHelper.php';
require_once __DIR__ . '/PushHelper.php';

class NotificacaoQueueHelper
{
    /**
     * Busca proximos N canais pendentes prontos para envio.
     */
    public static function proximosLote(int $limite = 50): array
    {
        $canalModel = new NotificacaoCanal();
        return $canalModel->proximosPendentes($limite);
    }

    /**
     * Processa um canal individual. Eh idempotente: o lock otimista garante
     * que apenas um worker processe o mesmo canal.
     *
     * @return string Status final aplicado (enviado|falho|ignorado|skip)
     */
    public static function processarCanal(array $canalRow): string
    {
        $canalId = (int)$canalRow['id'];
        $canalModel = new NotificacaoCanal();
        $tentativaModel = new NotificacaoTentativa();
        $dispatchModel = new NotificacaoDispatch();

        if (!$canalModel->marcarEnviando($canalId)) {
            // Outro worker pegou ou ja foi processado
            return 'skip';
        }

        $canalAtual = $canalModel->buscarPorId($canalId) ?: $canalRow;
        $tentativaN = (int)($canalAtual['tentativas'] ?? 1);
        $maxTentativas = (int)($canalAtual['max_tentativas'] ?? 5);
        $canalTipo = (string)$canalAtual['canal'];

        $resultado = self::roteador($canalTipo, $canalAtual, (array)$canalRow);

        $tentativaModel->registrar([
            'canal_id' => $canalId,
            'tentativa_n' => $tentativaN,
            'codigo_resposta' => $resultado['code'] ?? null,
            'corpo_resposta' => $resultado['response'] ?? null,
            'erro' => $resultado['error'] ?? null,
            'proxima_em' => null,
        ]);

        if (!empty($resultado['ok'])) {
            $canalModel->marcarEnviado($canalId, $resultado['provider'] ?? null, $resultado['message_id'] ?? null);
            $dispatchModel->recalcularStatus((int)$canalAtual['dispatch_id']);
            return 'enviado';
        }

        if (!empty($resultado['ignorado'])) {
            $canalModel->marcarIgnorado($canalId, $resultado['motivo'] ?? ($resultado['error'] ?? 'ignorado'));
            $dispatchModel->recalcularStatus((int)$canalAtual['dispatch_id']);
            return 'ignorado';
        }

        // Falha
        if ($tentativaN < $maxTentativas) {
            $canalModel->agendarRetry($canalId, $tentativaN);
            $dispatchModel->recalcularStatus((int)$canalAtual['dispatch_id']);
            return 'retry';
        }

        $canalModel->marcarFalho($canalId, $resultado['error'] ?? 'erro desconhecido', $resultado['provider'] ?? null);
        $dispatchModel->recalcularStatus((int)$canalAtual['dispatch_id']);
        return 'falho';
    }

    /**
     * Processa um lote inteiro com tempo limite (uso pelo cron).
     *
     * @param int $limite
     * @param int $tempoMaxSegundos
     * @return array<string,int> contadores [enviado, falho, ignorado, retry, skip, total]
     */
    public static function processarLote(int $limite = 50, int $tempoMaxSegundos = 50): array
    {
        $contadores = ['enviado' => 0, 'falho' => 0, 'ignorado' => 0, 'retry' => 0, 'skip' => 0, 'total' => 0];
        $inicio = time();

        $itens = self::proximosLote($limite);
        foreach ($itens as $row) {
            if ((time() - $inicio) >= $tempoMaxSegundos) {
                break;
            }
            $status = self::processarCanal($row);
            $contadores[$status] = ($contadores[$status] ?? 0) + 1;
            $contadores['total']++;
        }
        return $contadores;
    }

    /**
     * Roteia para o helper de canal correto.
     */
    private static function roteador(string $canalTipo, array $canalAtual, array $row): array
    {
        $assunto = (string)($canalAtual['assunto_render'] ?? ($row['assunto_render'] ?? ''));
        $corpo = (string)($canalAtual['corpo_render'] ?? ($row['corpo_render'] ?? ''));
        $usuarioId = (int)($row['destinatario_usuario_id'] ?? 0);
        $emailSnap = $row['destinatario_email_snapshot'] ?? null;
        $payloadExtra = [];
        if (!empty($canalAtual['payload_extra_json'])) {
            $payloadExtra = json_decode((string)$canalAtual['payload_extra_json'], true) ?: [];
        }
        $ctaUrl = $canalAtual['cta_url'] ?? null;

        switch ($canalTipo) {
            case 'in_app':
            case 'inbox':
                $acaoInbox = self::resolverAcaoNavegacao($payloadExtra, $ctaUrl !== null && $ctaUrl !== '' ? (string)$ctaUrl : null);
                $dadosNotif = [
                    'titulo' => $assunto !== '' ? $assunto : 'Notificacao',
                    'mensagem' => $corpo,
                    'tipo' => self::tipoInAppPorEvento((string)($row['evento'] ?? '')),
                    'icone' => $payloadExtra['icone'] ?? null,
                    'imagem' => $payloadExtra['imagem'] ?? null,
                    'acao' => $acaoInbox,
                    'prioridade' => self::mapearPrioridadeDispatch((string)($row['prioridade'] ?? 'media')),
                    'subtitulo' => $payloadExtra['subtitulo'] ?? null,
                ];
                $operadorId = isset($row['operador_id']) ? (int)$row['operador_id'] : null;
                return InAppHelper::entregar($usuarioId, $dadosNotif, $operadorId);

            case 'email':
                $emailDestino = $emailSnap;
                if (empty($emailDestino) && $usuarioId > 0) {
                    $clienteModel = new Cliente();
                    $cliente = $clienteModel->buscarPorId($usuarioId);
                    $emailDestino = $cliente['email'] ?? null;
                }
                if (empty($emailDestino)) {
                    return [
                        'ok' => false, 'provider' => 'smtp', 'message_id' => null, 'code' => 'NO_EMAIL',
                        'response' => null, 'error' => 'Sem email disponivel', 'ignorado' => true, 'motivo' => 'sem email'
                    ];
                }
                return EmailHelper::enviar([(string)$emailDestino], $assunto !== '' ? $assunto : 'Notificacao', $corpo);

            case 'push':
                $pushToken = null;
                if ($usuarioId > 0) {
                    $clienteModel = new Cliente();
                    $cliente = $clienteModel->buscarPorId($usuarioId);
                    $pushToken = $cliente['push_token'] ?? null;
                }
                if (empty($pushToken)) {
                    return [
                        'ok' => false, 'provider' => 'fcm', 'message_id' => null, 'code' => 'NO_TOKEN',
                        'response' => null, 'error' => 'Sem push_token', 'ignorado' => true, 'motivo' => 'sem token'
                    ];
                }
                // Mesma resolucao de acao que a inbox; data FCM espelha esse contrato.
                $acaoPush = self::resolverAcaoNavegacao($payloadExtra, $ctaUrl !== null && $ctaUrl !== '' ? (string)$ctaUrl : null);
                $dadosFcm = PushHelper::montarPayloadDataAlinhadoInbox(
                    $assunto !== '' ? $assunto : 'Notificacao',
                    $corpo,
                    $acaoPush,
                    $payloadExtra,
                    $ctaUrl !== null && $ctaUrl !== '' ? (string)$ctaUrl : null,
                    !empty($row['evento']) ? (string)$row['evento'] : null
                );
                return PushHelper::enviar((string)$pushToken, $assunto !== '' ? $assunto : 'Notificacao', $corpo, $dadosFcm);

            default:
                return [
                    'ok' => false, 'provider' => null, 'message_id' => null, 'code' => 'CANAL_INVALIDO',
                    'response' => null, 'error' => 'Canal nao suportado: ' . $canalTipo
                ];
        }
    }

    /**
     * Resolve a acao de navegacao de forma identica para inbox e push.
     *
     * Ordem:
     *  1) payload_extra['acao'] (array ou JSON em string);
     *  2) campos dispersos tipo / rota / parametros no payload_extra;
     *  3) fallback: cta_url => { tipo: navegar, rota: cta_url, parametros: null }.
     *
     * @param array $payloadExtra Conteudo mergeado do evento (icone, acao, ...).
     * @param string|null $ctaUrl URL ou path de CTA quando nao houver acao explicita.
     * @return array<string,mixed>|null
     */
    private static function resolverAcaoNavegacao(array $payloadExtra, ?string $ctaUrl): ?array
    {
        $acao = $payloadExtra['acao'] ?? null;

        if (is_string($acao) && trim($acao) !== '') {
            $dec = json_decode($acao, true);
            $acao = is_array($dec) ? $dec : null;
        }
        if (!is_array($acao)) {
            $acao = null;
        }

        if ($acao === null && (!empty($payloadExtra['tipo']) || !empty($payloadExtra['rota']))) {
            $tipo = trim((string)($payloadExtra['tipo'] ?? ''));
            $rota = trim((string)($payloadExtra['rota'] ?? ''));
            $paramRaw = $payloadExtra['parametros'] ?? null;
            $param = null;
            if (is_array($paramRaw)) {
                $param = $paramRaw;
            } elseif (is_string($paramRaw) && trim($paramRaw) !== '') {
                $paramDec = json_decode($paramRaw, true);
                $param = is_array($paramDec) ? $paramDec : $paramRaw;
            }

            $acao = [
                'tipo' => ($tipo !== '') ? $tipo : 'navegar',
                'rota' => $rota,
                'parametros' => $param,
            ];
        }

        if ($acao === null && $ctaUrl !== null && trim($ctaUrl) !== '') {
            $acao = ['tipo' => 'navegar', 'rota' => $ctaUrl, 'parametros' => null];
        }

        if ($acao === null) {
            return null;
        }

        if (!isset($acao['tipo']) || $acao['tipo'] === '' || $acao['tipo'] === null) {
            $acao['tipo'] = 'navegar';
        }

        return $acao;
    }

    private static function tipoInAppPorEvento(string $evento): string
    {
        if (strpos($evento, 'feedback') !== false) return 'feedback';
        if (strpos($evento, 'quiz') !== false) return 'quiz';
        if (strpos($evento, 'desafio') !== false) return 'desafio';
        if (strpos($evento, 'formacao') !== false) return 'formacao';
        if (strpos($evento, 'troca') !== false) return 'troca';
        if (strpos($evento, 'recompensa') !== false) return 'promocao';
        if (strpos($evento, 'wallet') !== false) return 'pontos';
        if (strpos($evento, 'desafio_grupo') !== false) return 'desafio_grupo';
        if (strpos($evento, 'broadcast') !== false || strpos($evento, 'campanha') !== false) return 'info';
        return 'info';
    }

    private static function mapearPrioridadeDispatch(string $p): string
    {
        $p = strtolower($p);
        if (in_array($p, ['alta', 'media', 'baixa'], true)) {
            return $p;
        }
        return 'media';
    }
}
