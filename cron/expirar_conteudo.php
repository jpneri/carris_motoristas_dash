<?php
/**
 * cron/expirar_conteudo.php
 *
 * Detecta conteudo (quiz/desafio/feedback/formacao) com data de expiracao proxima
 * e publica eventos `content.expiracao_risco` para os usuarios alvo.
 *
 * Sugestao de crontab (uma vez por dia):
 *   0 8 * * * /usr/bin/php /caminho/do/projeto/cron/expirar_conteudo.php >> /var/log/notif-cron.log 2>&1
 *
 * Observacao: este script eh seguro de rodar varias vezes (dedup por dedup_key).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Apenas CLI";
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/config/database.php';
require_once $root . '/helpers/NotificacaoHelper.php';

$pdo = getDatabase();
$log = function (string $m): void { echo '[' . date('Y-m-d H:i:s') . '] ' . $m . PHP_EOL; };

$tabelas = [
    ['tabela' => 'quiz', 'evento' => 'content.expiracao_risco', 'tipo' => 'quiz'],
    ['tabela' => 'desafio', 'evento' => 'content.expiracao_risco', 'tipo' => 'desafio'],
    ['tabela' => 'feedback', 'evento' => 'content.expiracao_risco', 'tipo' => 'feedback'],
    ['tabela' => 'formacao', 'evento' => 'content.expiracao_risco', 'tipo' => 'formacao'],
];

$janelaDias = 3; // avisar 3 dias antes
$total = 0;

foreach ($tabelas as $cfg) {
    try {
        // Tenta detectar coluna data_expiracao (padrao do schema atual)
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$cfg['tabela']}` LIKE 'data_expiracao'");
        $stmt->execute();
        $temColuna = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$temColuna) {
            $log('SKIP ' . $cfg['tabela'] . ': sem coluna data_expiracao');
            continue;
        }

        $sql = "SELECT id, nome, data_expiracao
                FROM `{$cfg['tabela']}`
                WHERE data_expiracao IS NOT NULL
                  AND data_expiracao >= CURDATE()
                  AND data_expiracao <= DATE_ADD(CURDATE(), INTERVAL :dias DAY)";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':dias', $janelaDias, PDO::PARAM_INT);
        $stmt->execute();
        $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($itens as $item) {
            $payload = [
                'entidade_tipo' => $cfg['tipo'],
                'entidade_id' => (int)$item['id'],
                'conteudo_nome' => $item['nome'] ?? '',
                'data_expiracao' => $item['data_expiracao'] ?? '',
                'dedup_key' => 'expiracao:' . $cfg['tipo'] . ':' . (int)$item['id'] . ':' . date('Y-m-d'),
            ];
            $eventoId = NotificacaoHelper::publicarEvento($cfg['evento'], $payload, [], []);
            if ($eventoId !== null) {
                $total++;
            }
        }
    } catch (\Throwable $e) {
        $log('ERRO ' . $cfg['tabela'] . ': ' . $e->getMessage());
    }
}

$log('expirar_conteudo: eventos publicados = ' . $total);
exit(0);
