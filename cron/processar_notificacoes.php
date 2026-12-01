<?php
/**
 * cron/processar_notificacoes.php
 *
 * Worker principal do motor de notificacoes.
 * Roda a cada 1 minuto, processa lote de canais pendentes (in_app/inbox/push/email).
 *
 * Sugestao de crontab:
 *   * * * * * /usr/bin/php /caminho/do/projeto/cron/processar_notificacoes.php >> /var/log/notif-worker.log 2>&1
 *
 * Garante:
 *  - lock via flock para evitar concorrencia
 *  - tempo limite por execucao
 *  - logs basicos em stdout (capturados pelo cron)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Esse script roda apenas em CLI";
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/config/notificacao.php';
require_once $root . '/helpers/NotificacaoQueueHelper.php';

$lockPath = (string)notificacaoConfig('worker.lock_path', sys_get_temp_dir() . '/notif_worker.lock');
$lote = (int)notificacaoConfig('worker.lote', 50);
$tempoMax = (int)notificacaoConfig('worker.tempo_max_segundos', 50);

$log = function (string $msg): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
};

$fp = fopen($lockPath, 'c');
if ($fp === false) {
    $log('ERRO: nao foi possivel abrir lock em ' . $lockPath);
    exit(1);
}

if (!flock($fp, LOCK_EX | LOCK_NB)) {
    $log('SKIP: outra execucao em andamento');
    fclose($fp);
    exit(0);
}

try {
    $log('Iniciando worker (lote=' . $lote . ', tempo_max=' . $tempoMax . 's)');
    $contadores = NotificacaoQueueHelper::processarLote($lote, $tempoMax);
    $log('Resultado: ' . json_encode($contadores, JSON_UNESCAPED_UNICODE));
} catch (\Throwable $e) {
    $log('EXCEPTION: ' . $e->getMessage());
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
exit(0);
