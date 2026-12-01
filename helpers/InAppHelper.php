<?php
/**
 * Helper para canal in_app/inbox: bridge para a tabela `notificacoes` existente.
 *
 * Mantem a tabela atual como inbox compativel com o app (nao remove nada).
 * Eh chamado pelo NotificacaoQueueHelper durante o processamento de canais.
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/../models/Notificacao.php';
require_once __DIR__ . '/../models/Cliente.php';

class InAppHelper
{
    /**
     * Resultado padronizado.
     *
     * @return array{ok:bool, provider:string, message_id:?string, code:?string, response:?string, error:?string}
     */
    private static function resultado(bool $ok, ?string $messageId = null, ?string $code = null, ?string $error = null): array
    {
        return [
            'ok' => $ok,
            'provider' => 'in_app_local',
            'message_id' => $messageId,
            'code' => $code,
            'response' => null,
            'error' => $error,
        ];
    }

    /**
     * Cria a notificacao na tabela `notificacoes` (mesmo formato usado hoje).
     *
     * @param int $usuarioId
     * @param array $dados [titulo, subtitulo?, mensagem?, tipo, icone?, imagem?, acao?, prioridade?, data_expiracao?]
     * @param int|null $operadorId Quando null, busca em aplicacao para preencher
     * @return array Resultado padronizado
     */
    public static function entregar(int $usuarioId, array $dados, ?int $operadorId = null): array
    {
        try {
            if ($operadorId === null || $operadorId <= 0) {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                $operadorId = isset($cliente['operador_id']) ? (int)$cliente['operador_id'] : 0;
            }
            if ($operadorId <= 0) {
                return self::resultado(false, null, 'NO_OPERADOR', 'Usuario sem operador associado');
            }

            $model = new Notificacao();
            $idCriado = $model->criar($usuarioId, (int)$operadorId, $dados);
            if ($idCriado === false || $idCriado <= 0) {
                return self::resultado(false, null, 'INSERT_FAIL', 'Falha ao inserir em notificacoes');
            }
            return self::resultado(true, (string)$idCriado, '200', null);
        } catch (\Throwable $e) {
            error_log('InAppHelper::entregar erro: ' . $e->getMessage());
            return self::resultado(false, null, 'EXCEPTION', $e->getMessage());
        }
    }
}
